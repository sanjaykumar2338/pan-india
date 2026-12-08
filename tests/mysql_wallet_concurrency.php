<?php

// Run separately from PHPUnit: php tests/mysql_wallet_concurrency.php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

if (config('database.default') !== 'mysql' || ! function_exists('pcntl_fork')) {
    fwrite(STDERR, "MySQL and pcntl are required.\n"); exit(2);
}
$name = 'phase5_wallet_'.getmypid();
$original = config('database.default');
DB::statement('CREATE DATABASE `'.$name.'`');
try {
    $settings = config('database.connections.mysql');
    $settings['database'] = $name;
    config(['database.connections.phase5' => $settings]);
    Artisan::call('migrate', ['--database' => 'phase5', '--force' => true]);
    DB::setDefaultConnection('phase5');
    $agent = User::factory()->create(['role' => 'agent', 'status' => 'active']);
    $service = app(WalletService::class);
    $wallet = $service->ensure($agent);
    $service->apply($wallet, 'credit', 30000, 'credit');
    DB::beginTransaction();
    DB::table('wallets')->where('id', $wallet->id)->lockForUpdate()->first();
    $service->apply($wallet, 'hold', 10000, 'parent-hold');
    $marker = tempnam(sys_get_temp_dir(), 'phase5-lock-');
    unlink($marker);
    $pid = pcntl_fork();
    if ($pid === 0) {
        config(['database.connections.phase5_child' => $settings]);
        DB::setDefaultConnection('phase5_child');
        file_put_contents($marker, 'attempting');
        try {
            app(WalletService::class)->apply($wallet, 'hold', 10000, 'child-hold');
            exit(1);
        } catch (ValidationException $e) {
            exit(0);
        }
    }
    if ($pid < 0) { throw new RuntimeException('Fork failed'); }
    for ($i = 0; $i < 100 && ! file_exists($marker); $i++) { usleep(10000); }
    usleep(200000);
    DB::commit();
    pcntl_waitpid($pid, $status);
    @unlink($marker);
    if (pcntl_wexitstatus($status) !== 0 || (int) DB::table('wallet_transactions')->where('type', 'hold')->count() !== 1 || (int) DB::table('wallets')->where('id', $wallet->id)->value('security_hold_paise') !== 10000) {
        throw new RuntimeException('Concurrent wallet spend was not rejected');
    }
    echo "PASS: independent MySQL connections serialized wallet holds.\n";
} finally {
    DB::setDefaultConnection($original);
    DB::disconnect('phase5');
    DB::statement('DROP DATABASE `'.$name.'`');
}
