<?php

use App\Http\Controllers\PlatformAdmin\AdminManagementController;
use App\Http\Controllers\PlatformAdmin\AdminProfileController;
use App\Http\Controllers\PlatformAdmin\DashboardController;
use App\Http\Controllers\PlatformAdmin\DisputeManagementController;
use App\Http\Controllers\PlatformAdmin\LogController;
use App\Http\Controllers\PlatformAdmin\PayoutManagementController;
use App\Http\Controllers\PlatformAdmin\ProductManagementController;
use App\Http\Controllers\PlatformAdmin\ReportExportController;
use App\Http\Controllers\PlatformAdmin\SettingController;
use App\Http\Controllers\PlatformAdmin\SupportTicketManagementController;
use App\Http\Controllers\PlatformAdmin\UserManagementController;
use App\Http\Controllers\PlatformAdmin\VerifikasiController;
use Illuminate\Support\Facades\Route;

Route::prefix('platform-admin')->name('platform-admin.')->middleware(['auth', 'platform.admin', 'admin.timeout'])->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'beranda'])->middleware('permission:dashboard.view')->name('dashboard');

    // Verifikasi produk
    Route::get('/verifikasi', [VerifikasiController::class, 'index'])->middleware('permission:products.verify')->name('verifikasi');
    Route::post('/verifikasi/bulk', [VerifikasiController::class, 'bulkVerify'])->middleware(['permission:products.verify', 'throttle:30,1'])->name('verifikasi.bulk');
    Route::post('/verifikasi/{id}', [VerifikasiController::class, 'verify'])->middleware(['permission:products.verify', 'throttle:30,1'])->name('verifikasi.verify');

    // Print / laporan & Export
    Route::match(['get', 'post'], '/print', [ReportExportController::class, 'print'])->name('print');
    Route::get('/export/excel', [ReportExportController::class, 'exportExcel'])->name('export.excel');

    // Komisi & Notifikasi (API endpoint realtime & SSE stream)
    Route::get('/commissions', [DashboardController::class, 'getCommissions'])->middleware('permission:dashboard.view')->name('commissions');
    Route::get('/notifications', [DashboardController::class, 'getNotifications'])->middleware('permission:notifications.view')->name('notifications');
    Route::post('/notifications/read', [DashboardController::class, 'markNotificationRead'])->middleware('permission:notifications.view')->name('notifications.read');
    Route::post('/notifications/read-all', [DashboardController::class, 'markAllNotificationsRead'])->middleware('permission:notifications.view')->name('notifications.read-all');
    Route::get('/notifications/stream', [DashboardController::class, 'streamNotifications'])->middleware('permission:notifications.view')->name('notifications.stream');

    // Manajemen User & Banding Suspend
    Route::get('/users', [UserManagementController::class, 'users'])->middleware('permission:users.view')->name('users');
    Route::get('/users/suggest', [UserManagementController::class, 'userSuggest'])->middleware(['permission:users.view', 'throttle:60,1'])->name('users.suggest');
    Route::get('/users/appeals', [UserManagementController::class, 'appeals'])->middleware('permission:appeals.manage')->name('users.appeals');
    Route::get('/users/{id}/detail', [UserManagementController::class, 'sellerDetail'])->middleware('permission:users.view')->name('users.detail');
    Route::post('/users/{id}/suspend', [UserManagementController::class, 'suspend'])->middleware(['permission:users.suspend', 'throttle:15,1'])->name('users.suspend');
    Route::post('/users/{id}/activate', [UserManagementController::class, 'activate'])->middleware(['permission:users.activate', 'throttle:15,1'])->name('users.activate');
    Route::post('/users/appeals/{id}/approve', [UserManagementController::class, 'approveAppeal'])->middleware(['permission:appeals.manage', 'throttle:15,1'])->name('users.appeals.approve');
    Route::post('/users/appeals/{id}/reject', [UserManagementController::class, 'rejectAppeal'])->middleware(['permission:appeals.manage', 'throttle:15,1'])->name('users.appeals.reject');

    // Pusat Bantuan / Support Tickets (Platform Admin)
    Route::prefix('tickets')->name('tickets.')->group(function () {
        Route::get('/', [SupportTicketManagementController::class, 'index'])->middleware('permission:tickets.view')->name('index');
        Route::get('/{id}', [SupportTicketManagementController::class, 'show'])->middleware('permission:tickets.view')->name('show');
        Route::post('/{id}/reply', [SupportTicketManagementController::class, 'reply'])->middleware(['permission:tickets.reply', 'throttle:20,1'])->name('reply');
        Route::post('/{id}/status', [SupportTicketManagementController::class, 'updateStatus'])->middleware(['permission:tickets.reply', 'throttle:20,1'])->name('status');
    });

    // Manajemen Payout
    Route::get('/payouts', [PayoutManagementController::class, 'index'])->middleware('permission:payouts.view')->name('payouts.index');
    Route::get('/payouts/export', [PayoutManagementController::class, 'export'])->middleware('permission:payouts.view')->name('payouts.export');
    Route::get('/payouts/{id}', [PayoutManagementController::class, 'show'])->whereNumber('id')->middleware('permission:payouts.view')->name('payouts.show');
    Route::get('/payouts/{id}/proof', [PayoutManagementController::class, 'downloadProof'])->whereNumber('id')->middleware('permission:payouts.view')->name('payouts.proof');
    Route::post('/payouts/{id}/process', [PayoutManagementController::class, 'startProcessing'])->whereNumber('id')->middleware(['permission:payouts.approve', 'throttle:15,1'])->name('payouts.process');
    Route::post('/payouts/{id}/hold', [PayoutManagementController::class, 'hold'])->whereNumber('id')->middleware(['permission:payouts.reject', 'throttle:15,1'])->name('payouts.hold');
    Route::post('/payouts/{id}/complete', [PayoutManagementController::class, 'complete'])->whereNumber('id')->middleware(['permission:payouts.approve', 'throttle:15,1'])->name('payouts.complete');
    Route::post('/payouts/{id}/approve', [PayoutManagementController::class, 'approve'])->whereNumber('id')->middleware(['permission:payouts.approve', 'throttle:15,1'])->name('payouts.approve');
    Route::post('/payouts/{id}/reject', [PayoutManagementController::class, 'reject'])->whereNumber('id')->middleware(['permission:payouts.reject', 'throttle:15,1'])->name('payouts.reject');

    // Manajemen Produk
    Route::get('/products', [ProductManagementController::class, 'index'])->middleware('permission:products.view')->name('products.index');
    Route::post('/products/{id}/takedown', [ProductManagementController::class, 'takedown'])->middleware(['permission:products.manage', 'throttle:20,1'])->name('products.takedown');
    Route::post('/products/{id}/restore', [ProductManagementController::class, 'restore'])->middleware(['permission:products.manage', 'throttle:20,1'])->name('products.restore');

    // Log & Audit
    Route::get('/logs/activity', [LogController::class, 'activityLogs'])->middleware('permission:logs.view')->name('logs.activity');
    Route::get('/logs/activity/export-archive', [LogController::class, 'exportArchive'])->middleware('permission:logs.view')->name('logs.activity.export-archive');
    Route::get('/logs/activity/suggest', [LogController::class, 'activitySuggest'])->middleware(['permission:logs.view', 'throttle:60,1'])->name('logs.activity.suggest');
    Route::get('/logs/transactions', [LogController::class, 'transactionLogs'])->middleware('permission:transactions.view')->name('logs.transactions');
    Route::get('/logs/transactions/suggest', [LogController::class, 'transactionSuggest'])->middleware(['permission:transactions.view', 'throttle:60,1'])->name('logs.transactions.suggest');

    // Pengaturan Platform & Broadcast
    Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
    Route::get('/settings/finance', [SettingController::class, 'finance'])->middleware('permission:settings.finance.view')->name('settings.finance');
    Route::post('/settings', [SettingController::class, 'updateSettings'])->middleware(['permission:settings.finance.update', 'throttle:10,1'])->name('settings.update');
    Route::get('/settings/emergency', [SettingController::class, 'emergency'])->middleware('permission:settings.emergency.view')->name('settings.emergency.index');
    Route::post('/settings/emergency-switches', [SettingController::class, 'updateEmergencySwitches'])->middleware(['permission:settings.emergency.update', 'throttle:10,1'])->name('settings.emergency');
    Route::get('/settings/announcements', [SettingController::class, 'announcements'])->middleware('permission:announcements.view')->name('settings.announcements');
    Route::post('/settings/broadcast', [SettingController::class, 'storeBroadcast'])->middleware(['permission:announcements.create', 'throttle:15,1'])->name('settings.broadcast.store');
    Route::post('/settings/broadcast/{id}/toggle', [SettingController::class, 'toggleBroadcast'])->middleware(['permission:announcements.toggle', 'throttle:20,1'])->name('settings.broadcast.toggle');
    Route::delete('/settings/broadcast/{id}', [SettingController::class, 'deleteBroadcast'])->middleware(['permission:announcements.delete', 'throttle:15,1'])->name('settings.broadcast.delete');

    // Profil, Password, Avatar & Sesi
    Route::post('/password/update', [AdminProfileController::class, 'updatePassword'])->middleware(['permission:profile.manage', 'throttle:10,1'])->name('password.update');
    Route::post('/profile/update', [AdminProfileController::class, 'updateProfile'])->middleware(['permission:profile.manage', 'throttle:15,1'])->name('profile.update');
    Route::delete('/profile/avatar', [AdminProfileController::class, 'deleteAvatar'])->middleware(['permission:profile.manage', 'throttle:15,1'])->name('profile.avatar.delete');
    Route::get('/sessions', [AdminProfileController::class, 'getActiveSessions'])->middleware('permission:profile.manage')->name('sessions.index');
    Route::post('/sessions/revoke-others', [AdminProfileController::class, 'revokeOtherSessions'])->middleware(['permission:profile.manage', 'throttle:10,1'])->name('sessions.revoke-others');

    // Manajemen akun admin
    Route::get('/admins', [AdminManagementController::class, 'index'])->middleware('permission:admins.manage')->name('admins.index');
    Route::get('/admins/{id}', [AdminManagementController::class, 'show'])->middleware('permission:admins.manage')->name('admins.show');
    Route::post('/admins', [AdminManagementController::class, 'store'])->middleware(['permission:admins.manage', 'throttle:10,1'])->name('admins.store');
    Route::post('/admins/{id}/status', [AdminManagementController::class, 'toggleStatus'])->middleware(['permission:admins.manage', 'throttle:10,1'])->name('admins.status');
    Route::post('/admins/{id}/reset-password', [AdminManagementController::class, 'resetPassword'])->middleware(['permission:admins.manage', 'throttle:10,1'])->name('admins.reset-password');
    Route::post('/admins/{id}/sessions/revoke', [AdminManagementController::class, 'revokeSessions'])->middleware(['permission:admins.manage', 'throttle:10,1'])->name('admins.sessions.revoke');

    // Manajemen Sengketa & Refund Pembeli
    Route::get('/disputes', [DisputeManagementController::class, 'index'])->middleware('permission:disputes.view')->name('disputes.index');
    Route::get('/disputes/{id}', [DisputeManagementController::class, 'show'])->middleware('permission:disputes.view')->name('disputes.show');
    Route::post('/disputes/{id}/review', [DisputeManagementController::class, 'startReview'])->middleware(['permission:disputes.manage', 'throttle:15,1'])->name('disputes.review');
    Route::post('/disputes/{id}/refund', [DisputeManagementController::class, 'processRefund'])->middleware(['permission:disputes.manage', 'throttle:10,1'])->name('disputes.refund');
    Route::post('/disputes/{id}/reject', [DisputeManagementController::class, 'rejectDispute'])->middleware(['permission:disputes.manage', 'throttle:10,1'])->name('disputes.reject');
});
