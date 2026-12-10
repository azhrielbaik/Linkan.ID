<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model
{
    protected $fillable = [
        'name',
        'label',
        'description',
        'is_platform',
    ];

    protected function casts(): array
    {
        return [
            'is_platform' => 'boolean',
        ];
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions');
    }

    public static function platformAdminNames(): array
    {
        return static::where('is_platform', true)->pluck('name')->all();
    }
}
