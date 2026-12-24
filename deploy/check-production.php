<?php

// Read-only deployment check. Run over SSH from the private app directory.
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use Illuminate\Support\Facades\DB;

$checks = [
    'PHP 8.4.1+' => PHP_VERSION_ID >= 80401,
    'production environment' => app()->environment('production'),
    'debug disabled' => config('app.debug') === false,
    'HTTPS URL' => str_starts_with((string) config('app.url'), 'https://') && ! str_contains((string) config('app.url'), 'example.com'),
    'application key' => (string) config('app.key') !== '',
    'MySQL selected' => config('database.default') === 'mysql',
    'database credentials filled' => ! str_starts_with((string) config('database.connections.mysql.database'), 'replace_') && ! str_starts_with((string) config('database.connections.mysql.username'), 'replace_') && ! str_starts_with((string) config('database.connections.mysql.password'), 'replace_') && (string) config('database.connections.mysql.password') !== '',
    'SMTP selected' => config('mail.default') === 'smtp',
    'SMTP host filled' => ! str_starts_with((string) config('mail.mailers.smtp.host'), 'replace_'),
    'SMTP credentials filled' => ! str_starts_with((string) config('mail.mailers.smtp.username'), 'replace_') && ! str_starts_with((string) config('mail.mailers.smtp.password'), 'replace_') && (string) config('mail.mailers.smtp.password') !== '',
    'verified sender filled' => ! str_starts_with((string) config('mail.from.address'), 'replace_'),
    'Super Admin reset recipient configured' => filter_var((string) config('auth.super_admin_reset_email'), FILTER_VALIDATE_EMAIL) !== false,
    'database sessions, cache and queue' => config('session.driver') === 'database' && config('cache.default') === 'database' && config('queue.default') === 'database',
    'Razorpay test mode' => config('services.razorpay.mode') === 'test' && config('services.razorpay.live_enabled') === false,
    'courier mutations disabled' => config('services.delhivery.mutations_enabled') === false,
    'compiled assets' => is_file(dirname(__DIR__).'/public/build/manifest.json') && is_file(dirname(__DIR__, 2).'/public_html/build/manifest.json'),
    'writable storage' => is_writable(dirname(__DIR__).'/storage/framework/views') && is_writable(dirname(__DIR__).'/storage/logs'),
    'private KYC path' => is_dir(dirname(__DIR__).'/storage/app/private'),
];
try {
    DB::select('SELECT 1');
    $checks['MySQL connection'] = true;
    $checks['no demo accounts'] = ! User::whereIn('email', ['admin@example.test', 'agent@example.test'])->exists();
} catch (Throwable $e) {
    $checks['MySQL connection'] = false;
    $checks['no demo accounts'] = false;
}
$failed = false;
foreach ($checks as $name => $passed) {
    echo ($passed ? 'PASS' : 'FAIL').": $name\n";
    $failed = $failed || ! $passed;
}
exit($failed ? 1 : 0);
