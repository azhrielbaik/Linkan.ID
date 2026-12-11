<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'username',
        'custom_link',
        'is_link_active',
        'bio',
        'avatar',
        'google_id',
        'role',
        'platform_admin_is_active',
        'suspended_at',
        'suspended_until',
        'suspend_reason',
        'notification_preferences',
        'last_email_change_requested_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_link_active' => 'boolean',
            'suspended_at' => 'datetime',
            'suspended_until' => 'datetime',
            'platform_admin_is_active' => 'boolean',
            'notification_preferences' => 'array',
            'last_email_change_requested_at' => 'datetime',
        ];
    }

    /** Cek apakah akun sedang di-suspend */
    public function isSuspended(): bool
    {
        if (is_null($this->suspended_at)) {
            return false;
        }

        // Jika memiliki batas waktu dan waktu sekarang sudah melewati batas, masa suspend selesai
        if ($this->suspended_until && now()->greaterThan($this->suspended_until)) {
            return false;
        }

        return true;
    }

    /**
     * Cek apakah user memiliki role tertentu.
     */
    public function hasRole(string|array ...$roles): bool
    {
        $rolesList = [];
        foreach ($roles as $role) {
            if (is_array($role)) {
                $rolesList = array_merge($rolesList, $role);
            } else {
                $rolesList[] = $role;
            }
        }

        return in_array($this->role, $rolesList, true);
    }

    public function isPlatformAdmin(): bool
    {
        if ($this->role === 'admin_platform') {
            return true;
        }

        return Role::where('name', $this->role)
            ->where('is_platform', true)
            ->exists();
    }

    public function isPlatformAdminActive(): bool
    {
        return $this->isPlatformAdmin() && $this->platform_admin_is_active !== false;
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->role === 'admin_platform') {
            return true;
        }

        return Role::where('name', $this->role)
            ->whereHas('permissions', function ($query) use ($permission) {
                $query->where('permissions.name', $permission);
            })
            ->exists();
    }

    public function platformAdminHomeRouteName(): string
    {
        $routePermissions = [
            'dashboard.view' => 'platform-admin.dashboard',
            'users.view' => 'platform-admin.users',
            'products.verify' => 'platform-admin.verifikasi',
            'products.view' => 'platform-admin.products.index',
            'payouts.view' => 'platform-admin.payouts.index',
            'tickets.view' => 'platform-admin.tickets.index',
            'disputes.view' => 'platform-admin.disputes.index',
            'announcements.view' => 'platform-admin.settings.announcements',
            'settings.finance.view' => 'platform-admin.settings.finance',
            'settings.emergency.view' => 'platform-admin.settings.emergency.index',
            'logs.view' => 'platform-admin.logs.activity',
            'transactions.view' => 'platform-admin.logs.transactions',
            'admins.manage' => 'platform-admin.admins.index',
        ];

        foreach ($routePermissions as $permission => $routeName) {
            if ($this->hasPermission($permission)) {
                return $routeName;
            }
        }

        return 'platform-admin.settings.index';
    }

    public function shortlinks(): HasMany
    {
        return $this->hasMany(Shortlink::class);
    }

    public function shortlinkClicks(): HasMany
    {
        return $this->hasMany(ShortlinkClick::class);
    }

    public function digitalProducts(): HasMany
    {
        return $this->hasMany(DigitalProduct::class);
    }

    public function suspensionAppeals(): HasMany
    {
        return $this->hasMany(SuspensionAppeal::class);
    }

    public function appearances(): HasMany
    {
        return $this->hasMany(Appearance::class);
    }

    public function payoutTransactions(): HasMany
    {
        return $this->hasMany(PayoutTransaction::class);
    }

    public function payoutDetail(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(UserPayoutDetail::class);
    }

    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(Dispute::class, 'seller_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }
}
