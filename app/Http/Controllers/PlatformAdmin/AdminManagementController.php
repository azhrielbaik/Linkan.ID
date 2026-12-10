<?php

namespace App\Http\Controllers\PlatformAdmin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminManagementController extends Controller
{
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

    public function updateRole(Request $request, int $id)
    {
        $request->validate([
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

        $admin = User::findOrFail($id);

        if ($admin->role === 'admin_platform') {
            return back()->with('error', 'Role Super Admin tidak dapat diubah.');
        }

        $oldRole = $admin->role;
        $newRole = $request->input('role');

        DB::transaction(function () use ($admin, $oldRole, $newRole) {
            $admin->role = $newRole;
            $admin->save();

            ActivityLogger::log(
                'update_platform_admin_role',
                "Mengubah role admin platform {$admin->name}: {$oldRole} -> {$newRole}",
                [
                    'admin_id' => $admin->id,
                    'old_role' => $oldRole,
                    'new_role' => $newRole,
                ]
            );
        });

        return back()->with('success', "Role admin {$admin->name} berhasil diperbarui.");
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
