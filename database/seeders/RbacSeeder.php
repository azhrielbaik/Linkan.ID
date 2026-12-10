<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RbacSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'dashboard.view' => 'Melihat dashboard platform',
            'notifications.view' => 'Melihat notifikasi platform',
            'profile.manage' => 'Mengelola profil admin',
            'admins.manage' => 'Mengelola akun dan role admin',
            'users.view' => 'Melihat data pengguna',
            'users.suspend' => 'Men-suspend pengguna',
            'users.activate' => 'Mengaktifkan pengguna',
            'appeals.manage' => 'Mengelola banding akun',
            'products.view' => 'Melihat data produk',
            'products.verify' => 'Memverifikasi produk',
            'products.manage' => 'Mengelola status produk',
            'payouts.view' => 'Melihat payout',
            'payouts.approve' => 'Menyetujui payout',
            'payouts.reject' => 'Menolak payout',
            'transactions.view' => 'Melihat transaksi',
            'tickets.view' => 'Melihat tiket dukungan',
            'tickets.reply' => 'Menanggapi tiket dukungan',
            'disputes.view' => 'Melihat sengketa',
            'disputes.manage' => 'Mengelola sengketa',
            'announcements.view' => 'Melihat pengumuman',
            'announcements.create' => 'Membuat pengumuman',
            'announcements.toggle' => 'Mengaktifkan atau menonaktifkan pengumuman',
            'announcements.delete' => 'Menghapus pengumuman',
            'settings.finance.view' => 'Melihat pengaturan finansial',
            'settings.finance.update' => 'Mengubah pengaturan finansial',
            'settings.emergency.view' => 'Melihat sakelar darurat',
            'settings.emergency.update' => 'Mengubah sakelar darurat',
            'logs.view' => 'Melihat log aktivitas',
        ];

        foreach ($permissions as $name => $label) {
            Permission::updateOrCreate(
                ['name' => $name],
                ['label' => $label, 'description' => $label]
            );
        }

        $roles = [
            'admin_platform' => [
                'label' => 'Super Admin',
                'description' => 'Akses penuh ke seluruh fitur platform.',
                'permissions' => [],
            ],
            'admin_content' => [
                'label' => 'Admin Konten',
                'description' => 'Mengelola pengumuman platform.',
                'permissions' => [
                    'notifications.view',
                    'profile.manage',
                    'announcements.view',
                    'announcements.create',
                    'announcements.toggle',
                    'announcements.delete',
                ],
            ],
            'admin_verification' => [
                'label' => 'Admin Verifikasi',
                'description' => 'Memverifikasi dan mengelola produk.',
                'permissions' => [
                    'notifications.view',
                    'profile.manage',
                    'products.view',
                    'products.verify',
                    'products.manage',
                ],
            ],
            'admin_user' => [
                'label' => 'Admin Pengguna',
                'description' => 'Mengelola pengguna dan banding akun.',
                'permissions' => [
                    'notifications.view',
                    'profile.manage',
                    'users.view',
                    'users.suspend',
                    'users.activate',
                    'appeals.manage',
                ],
            ],
            'admin_finance' => [
                'label' => 'Admin Keuangan',
                'description' => 'Mengelola payout dan pengaturan finansial.',
                'permissions' => [
                    'notifications.view',
                    'profile.manage',
                    'payouts.view',
                    'payouts.approve',
                    'payouts.reject',
                    'transactions.view',
                    'settings.finance.view',
                    'settings.finance.update',
                ],
            ],
            'admin_support' => [
                'label' => 'Admin Dukungan',
                'description' => 'Menangani tiket dan sengketa.',
                'permissions' => [
                    'notifications.view',
                    'profile.manage',
                    'tickets.view',
                    'tickets.reply',
                    'disputes.view',
                    'disputes.manage',
                ],
            ],
            'admin_emergency' => [
                'label' => 'Admin Darurat',
                'description' => 'Mengelola sakelar darurat platform.',
                'permissions' => [
                    'notifications.view',
                    'profile.manage',
                    'settings.emergency.view',
                    'settings.emergency.update',
                ],
            ],
        ];

        foreach ($roles as $name => $config) {
            $role = Role::updateOrCreate(
                ['name' => $name],
                [
                    'label' => $config['label'],
                    'description' => $config['description'],
                    'is_platform' => true,
                ]
            );

            if ($name === 'admin_platform') {
                continue;
            }

            $permissionIds = Permission::whereIn('name', $config['permissions'])->pluck('id');
            $role->permissions()->sync($permissionIds);
        }
    }
}
