<?php

// Run over SSH from the private app directory: php deploy/create-admin.php
// No password is accepted as a command-line argument or written to a file.
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\CommissionSetting;
use App\Models\CourierProvider;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Question\Question;

if (! app()->environment('production') || config('app.debug') !== false || ! stream_isatty(STDIN)) {
    fwrite(STDERR, "Run interactively with APP_ENV=production and APP_DEBUG=false.\n");
    exit(1);
}

$input = new ArgvInput;
$output = new ConsoleOutput;
$helper = new QuestionHelper;
$name = trim((string) $helper->ask($input, $output, new Question('Admin name: ')));
$email = strtolower(trim((string) $helper->ask($input, $output, new Question('Admin email: '))));
$passwordQuestion = new Question('Admin password (16+ characters): ');
$passwordQuestion->setHidden(true);
$passwordQuestion->setHiddenFallback(false);
$password = (string) $helper->ask($input, $output, $passwordQuestion);
$confirmQuestion = new Question('Confirm password: ');
$confirmQuestion->setHidden(true);
$confirmQuestion->setHiddenFallback(false);
$confirm = (string) $helper->ask($input, $output, $confirmQuestion);

if ($name === '' || strlen($name) > 100 || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 16 || $password !== $confirm) {
    fwrite(STDERR, "Invalid name, email or password confirmation.\n");
    exit(1);
}
if (User::where('email', $email)->exists()) {
    fwrite(STDERR, "Email already exists; no account was changed.\n");
    exit(1);
}

DB::transaction(function () use ($name, $email, $password) {
    User::create(['name' => $name, 'email' => $email, 'password' => $password, 'role' => 'super_admin', 'status' => 'active']);
    $provider = CourierProvider::firstOrCreate(['code' => 'delhivery'], ['name' => 'Delhivery One', 'enabled' => false, 'environment' => 'sandbox', 'connection_status' => 'not_connected', 'master_wallet_alert_paise' => 200000]);
    CommissionSetting::firstOrCreate(['courier_provider_id' => $provider->id], ['type' => 'fixed', 'fixed_paise' => 0, 'percentage_basis_points' => 0]);
    foreach (['app_name' => 'Courier Portal', 'minimum_recharge_paise' => '50000', 'security_hold_paise' => '20000', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata'] as $key => $value) {
        SystemSetting::firstOrCreate(['key' => $key], ['value' => $value]);
    }
});

unset($password, $confirm);
$output->writeln('<info>Admin created. Delhivery remains disabled.</info>');
