<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DelhiveryAdminController;
use App\Http\Controllers\DelhiveryController;
use App\Http\Controllers\RazorpayWebhookController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\WalletRechargeController;
use App\Http\Middleware\RequireRole;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/razorpay', RazorpayWebhookController::class)->name('razorpay.webhook');
Route::get('/', fn () => redirect()->route(! auth()->check() ? 'login' : (auth()->user()->isAdmin() ? 'admin.dashboard' : (auth()->user()->isActiveAgent() ? 'agent.dashboard' : 'agent.status'))));
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'loginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
    Route::get('/register', [AuthController::class, 'registerForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.store');
    Route::get('/forgot-password', [AuthController::class, 'forgotForm'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'forgot'])->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'reset'])->name('password.update');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
Route::get('/agent/status', fn () => view('agent.status'))->middleware('auth')->name('agent.status');
Route::middleware(['auth', RequireRole::class.':super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/agents', [AdminController::class, 'agents'])->name('agents');
    Route::get('/agents/{agent}', [AdminController::class, 'showAgent'])->name('agent.show');
    Route::patch('/agents/{agent}/status', [AdminController::class, 'status'])->name('agent.status');
    Route::get('/documents/{document}', [AdminController::class, 'document'])->name('document');
    Route::get('/parcels', [AdminController::class, 'shipments'])->name('parcels');
    Route::post('/parcels/{shipment}/reconcile', [DelhiveryAdminController::class, 'reconcileShipment'])->name('parcels.reconcile');
    Route::get('/pickup-locations', [DelhiveryAdminController::class, 'locations'])->name('pickup-locations');
    Route::post('/pickup-locations/{location}/register', [DelhiveryAdminController::class, 'register'])->name('pickup-locations.register');
    Route::post('/pickup-locations/{location}/resolve', [DelhiveryAdminController::class, 'resolveLocation'])->name('pickup-locations.resolve');
    Route::get('/pickup-requests', [DelhiveryAdminController::class, 'requests'])->name('pickup-requests');
    Route::post('/pickup-requests/{pickup}/resolve', [DelhiveryAdminController::class, 'resolvePickup'])->name('pickup-requests.resolve');
    Route::get('/transactions', [AdminController::class, 'transactions'])->name('transactions');
    Route::get('/wallets', [AdminController::class, 'transactions'])->name('wallets');
    Route::get('/reports', [AdminController::class, 'reports'])->name('reports');
    Route::get('/reports/recharges.csv', [AdminController::class, 'rechargesCsv'])->name('recharges.csv');
    Route::get('/courier-apis', [SettingsController::class, 'providers'])->name('providers');
    Route::put('/courier-apis/{provider}', [SettingsController::class, 'provider'])->name('provider.update');
    Route::get('/settings', [SettingsController::class, 'business'])->name('settings');
    Route::put('/settings', [SettingsController::class, 'saveBusiness'])->name('settings.update');
    Route::get('/commission-settings', [SettingsController::class, 'commissions'])->name('commissions');
    Route::get('/commission-settings/quote', [SettingsController::class, 'quote'])->name('commissions.quote');
});
Route::middleware(['auth', RequireRole::class.':agent'])->prefix('agent')->name('agent.')->group(function () {
    Route::get('/', [AgentController::class, 'dashboard'])->name('dashboard');
    Route::get('/shipments', [AgentController::class, 'shipments'])->name('shipments');
    Route::get('/book-parcel', [DelhiveryController::class, 'form'])->name('book-parcel');
    Route::post('/book-parcel/quote', [DelhiveryController::class, 'quote'])->name('book-parcel.quote');
    Route::post('/book-parcel', [DelhiveryController::class, 'book'])->name('book-parcel.store');
    Route::get('/pickup-request', [DelhiveryController::class, 'pickupForm'])->name('pickup-request');
    Route::post('/pickup-request', [DelhiveryController::class, 'pickup'])->name('pickup-request.store');
    Route::get('/transactions', [AgentController::class, 'transactions'])->name('transactions');
    Route::get('/wallet', [AgentController::class, 'wallet'])->name('wallet');
    Route::post('/wallet/recharge', [WalletRechargeController::class, 'create'])->name('wallet.recharge');
    Route::post('/wallet/callback', [WalletRechargeController::class, 'callback'])->name('wallet.callback');
    Route::get('/profile', [AgentController::class, 'profile'])->name('profile');
    Route::get('/{feature}', [AgentController::class, 'future'])->whereIn('feature', ['inward-entry', 'outward-entry', 'pickup-manifest', 'print-labels'])->name('future');
});
