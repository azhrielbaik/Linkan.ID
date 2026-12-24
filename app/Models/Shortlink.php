<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

class Shortlink extends Model
{
    public const RESERVED_SLUGS = [
        'login',
        'register',
        'logout',
        'checkout',
        'product',
        'bantuan',
        'review',
        'pricing',
        'faq',
        'about',
        'contact',
        'forgot-password',
        'verify-otp',
        'create-new-password',
        'password-reset-success',
        'admin',
        'platform-admin',
        'auth',
        'lang',
        'track-click',
        'midtrans',
        'midtrans-callback',
        'cart',
        'transaction',
        'api',
        'storage',
        'dashboard',
        'settings',
        'microsites',
        'shortlinks',
        'p',
        'up',
        'id',
        'en',
    ];

    protected $fillable = ['user_id', 'slug', 'destination', 'title', 'description', 'password', 'expires_at'];

    protected $hidden = ['password'];

    protected $casts = [
        'user_id' => 'integer',
        'expires_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function clicks(): HasMany
    {
        return $this->hasMany(ShortlinkClick::class);
    }

    public function hasPassword(): bool
    {
        return is_string($this->password) && $this->password !== '';
    }

    public function isPasswordHashed(): bool
    {
        return $this->hasPassword() && password_get_info($this->password)['algo'] !== null;
    }

    public function getPlaintextPassword(): ?string
    {
        if (! $this->hasPassword() || $this->isPasswordHashed()) {
            return null;
        }

        try {
            return Crypt::decryptString($this->password);
        } catch (DecryptException) {
            return null;
        }
    }

    public function isPasswordEncrypted(): bool
    {
        return $this->getPlaintextPassword() !== null;
    }

    public function matchesPassword(string $input): bool
    {
        if (! $this->hasPassword()) {
            return false;
        }

        if ($this->isPasswordHashed()) {
            return Hash::check($input, $this->password);
        }

        $decrypted = $this->getPlaintextPassword();
        if ($decrypted !== null) {
            return hash_equals($decrypted, $input);
        }

        return hash_equals($this->password, $input);
    }

    public function unlockToken(): string
    {
        return hash('sha256', (string) $this->password);
    }

    public function hasSafeDestination(): bool
    {
        $scheme = strtolower((string) parse_url((string) $this->destination, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true);
    }
}
