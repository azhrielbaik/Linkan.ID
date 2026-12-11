<?php

namespace App\Http\Controllers\PlatformAdmin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Auth\PasswordResetOtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminManagementController extends Controller
{
    public function __construct(private PasswordResetOtpService $passwordResetOtpService) {}

    public function index()
    {
        $roles = Role::where('is_platform', true)
            ->where('name', '!=', 'admin_platform')
            ->orderBy('label')
            ->get();

        $admins = User::whereIn('role', Role::platformAdminNames())
            ->orderBy('role')
            ->orderBy('name')
            ->get();

        return view('platformadmin.admins.index', compact('roles', 'admins'));
    }

    public function show(Request $request, int $id)
    {
        $admin = User::findOrFail($id);

        if (! $admin->isPlatformAdmin()) {
            abort(404);
        }

        $activityLogs = ActivityLog::where('user_id', $admin->id)
            ->latest()
            ->limit(10)
            ->get();

        $lastLogin = ActivityLog::where('user_id', $admin->id)
            ->where('action', 'user_login')
            ->latest()
            ->first();

        $roleLabel = Role::where('name', $admin->role)->value('label') ?? $admin->role;

        $sessionCount = DB::table('sessions')
            ->where('user_id', $admin->id)
            ->count();

        if ($request->expectsJson()) {
            return response()->json([
                'admin' => [
                    'id' => $admin->id,
                    'name' => $admin->name,
                    'email' => $admin->email,
                    'role_label' => $roleLabel,
                    'is_super_admin' => $admin->role === 'admin_platform',
                    'is_active' => $admin->platform_admin_is_active !== false,
                    'created_at' => $admin->created_at->format('d M Y, H:i'),
                    'last_login' => $lastLogin?->created_at?->format('d M Y, H:i') ?? '-',
                    'session_count' => $sessionCount,
                ],
                'activity_logs' => $activityLogs->map(function (ActivityLog $log) {
                    return [
                        'created_at' => $log->created_at->format('d M Y, H:i'),
                        'action' => $log->action,
                        'description' => $log->description,
                    ];
                })->values(),
                'actions' => [
                    'status_url' => route('platform-admin.admins.status', $admin->id),
                    'reset_password_url' => route('platform-admin.admins.reset-password', $admin->id),
                    'revoke_sessions_url' => route('platform-admin.admins.sessions.revoke', $admin->id),
                    'activity_url' => route('platform-admin.logs.activity', ['search' => $admin->email]),
                ],
            ]);
        }

        return view('platformadmin.admins.show', compact(
            'admin',
            'activityLogs',
            'lastLogin',
            'sessionCount',
            'roleLabel'
        ));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8',
            'role' => [
                'required',
                Rule::exists('roles', 'name')->where('is_platform', true),
                Rule::notIn(['admin_platform']),
            ],
            'admin_password' => 'required|string',
        ]);

        if (! Hash::check($request->input('admin_password'), Auth::user()->password)) {
            return back()->withInput()->with('error', 'Password Super Admin tidak sesuai.');
        }

        $admin = DB::transaction(function () use ($request) {
            $admin = User::create([
                'name' => $request->input('name'),
                'email' => $request->input('email'),
                'username' => $this->generateUsername($request->input('name')),
                'password' => Hash::make($request->input('password')),
                'role' => $request->input('role'),
                'email_verified_at' => now(),
            ]);

            ActivityLogger::log(
                'create_platform_admin',
                "Menambahkan akun admin platform: {$admin->name} ({$admin->role})",
                [
                    'admin_id' => $admin->id,
                    'role' => $admin->role,
                ]
            );

            return $admin;
        });

        return back()->with('success', "Akun admin {$admin->name} berhasil ditambahkan.");
    }

    public function toggleStatus(Request $request, int $id)
    {
        $request->validate([
            'admin_password' => 'required|string',
        ]);

        if (! $this->verifySuperAdminPassword($request)) {
            return back()->with('error', 'Password Super Admin tidak sesuai.');
        }

        $admin = User::findOrFail($id);

        if ($admin->role === 'admin_platform') {
            return back()->with('error', 'Super Admin tidak dapat dinonaktifkan.');
        }

        $newStatus = ! $admin->platform_admin_is_active;

        DB::transaction(function () use ($admin, $newStatus) {
            $admin->platform_admin_is_active = $newStatus;
            $admin->save();

            if (! $newStatus) {
                DB::table('sessions')->where('user_id', $admin->id)->delete();
            }

            ActivityLogger::log(
                'toggle_platform_admin_status',
                "Mengubah status akun admin {$admin->name}: ".($newStatus ? 'aktif' : 'dinonaktifkan'),
                [
                    'admin_id' => $admin->id,
                    'is_active' => $newStatus,
                ]
            );
        });

        return back()->with(
            'success',
            "Akun admin {$admin->name} berhasil ".($newStatus ? 'diaktifkan' : 'dinonaktifkan').'.'
        );
    }

    public function resetPassword(Request $request, int $id)
    {
        $request->validate([
            'admin_password' => 'required|string',
        ]);

        if (! $this->verifySuperAdminPassword($request)) {
            return back()->with('error', 'Password Super Admin tidak sesuai.');
        }

        $admin = User::findOrFail($id);

        if (! $admin->isPlatformAdmin()) {
            abort(404);
        }

        $this->passwordResetOtpService->requestOtp($admin->email, $request->ip());

        ActivityLogger::log(
            'platform_admin_password_reset_requested',
            "Meminta instruksi reset password untuk admin {$admin->name}.",
            ['admin_id' => $admin->id]
        );

        return back()->with(
            'success',
            "Instruksi reset password telah dikirim ke {$admin->email} jika email tersebut terdaftar."
        );
    }

    public function revokeSessions(Request $request, int $id)
    {
        $request->validate([
            'admin_password' => 'required|string',
        ]);

        if (! $this->verifySuperAdminPassword($request)) {
            return back()->with('error', 'Password Super Admin tidak sesuai.');
        }

        $admin = User::findOrFail($id);

        if (! $admin->isPlatformAdmin()) {
            abort(404);
        }

        $deleted = DB::table('sessions')->where('user_id', $admin->id)->delete();

        ActivityLogger::log(
            'platform_admin_revoke_sessions',
            "Mencabut {$deleted} sesi login admin {$admin->name}.",
            ['admin_id' => $admin->id, 'sessions_revoked' => $deleted]
        );

        return back()->with('success', "Berhasil mencabut {$deleted} sesi login admin {$admin->name}.");
    }

    private function verifySuperAdminPassword(Request $request): bool
    {
        return Hash::check($request->input('admin_password'), Auth::user()->password);
    }

    private function generateUsername(string $name): string
    {
        $base = Str::slug($name, '');
        if ($base === '') {
            $base = 'admin';
        }

        $username = $base;
        while (User::where('username', $username)->exists()) {
            $username = $base.Str::lower(Str::random(6));
        }

        return $username;
    }
}
