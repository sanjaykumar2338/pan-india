<?php

namespace Database\Seeders;

use App\Models\AgentProfile;
use App\Models\CommissionSetting;
use App\Models\CourierProvider;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::updateOrCreate(['email' => 'admin@example.test'], ['name' => 'Super Admin', 'mobile' => '9000000001', 'password' => 'DemoAdmin#2026', 'role' => 'super_admin', 'status' => 'active']);
        $agent = User::updateOrCreate(['email' => 'agent@example.test'], ['name' => 'Demo Agent', 'mobile' => '9000000002', 'password' => 'DemoAgent#2026', 'role' => 'agent', 'status' => 'active']);
        AgentProfile::updateOrCreate(['user_id' => $agent->id], ['shop_name' => 'Demo Courier Shop', 'shop_address' => '123 Main Road', 'city' => 'Ahmedabad', 'state' => 'Gujarat', 'pincode' => '380001']);
        Wallet::firstOrCreate(['user_id' => $agent->id], ['balance_paise' => 0, 'security_hold_paise' => 0]);
        $provider = CourierProvider::firstOrCreate(['code' => 'delhivery'], ['name' => 'Delhivery One', 'enabled' => false, 'environment' => 'sandbox', 'connection_status' => 'not_connected', 'master_wallet_alert_paise' => 200000]);
        CommissionSetting::firstOrCreate(['courier_provider_id' => $provider->id], ['type' => 'fixed', 'fixed_paise' => 0, 'percentage_basis_points' => 0]);
        foreach (['app_name' => 'Courier Portal', 'minimum_recharge_paise' => '50000', 'security_hold_paise' => '20000', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata'] as $key => $value) {
            SystemSetting::firstOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
