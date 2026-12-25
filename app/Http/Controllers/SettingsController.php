<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProviderSettingsRequest;
use App\Http\Support\DisplayAmount;
use App\Models\AuditLog;
use App\Models\CourierProvider;
use App\Models\SystemSetting;
use App\Models\User;
use App\Notifications\MasterWalletLow;
use App\Services\Commission\CommissionCalculator;
use App\Services\Courier\DelhiveryProvider;
use Illuminate\Http\Request;
use Throwable;

class SettingsController extends Controller
{
    public function providers()
    {
        return view('admin.providers', ['providers' => CourierProvider::with('commission')->get()]);
    }

    public function provider(ProviderSettingsRequest $request, CourierProvider $provider)
    {
        $data = $request->validated();
        $oldBalance = $provider->recorded_master_wallet_paise;
        $oldThreshold = $provider->master_wallet_alert_paise;
        $before = $provider->only(['name', 'client_name', 'enabled', 'environment', 'master_wallet_alert_paise', 'recorded_master_wallet_paise']);
        $before['commission'] = $provider->commission?->only(['type', 'fixed_paise', 'percentage_basis_points']);
        $fields = array_filter(['client_name' => $data['client_name'] ?? null, 'name' => $data['name'], 'enabled' => $request->boolean('enabled'), 'environment' => $data['environment'], 'master_wallet_alert_paise' => $data['master_wallet_alert_paise'], 'api_token' => $data['api_token'] ?? null], fn ($v) => $v !== null);
        if ($provider->environment !== $data['environment'] || ! empty($data['api_token'])) {
            $fields['connection_status'] = 'not_connected';
        }
        if (array_key_exists('recorded_master_wallet_paise', $data) && $data['recorded_master_wallet_paise'] !== null) {
            $fields['recorded_master_wallet_paise'] = $data['recorded_master_wallet_paise'];
            $fields['master_wallet_recorded_at'] = now();
        }
        $provider->update($fields);
        $provider->commission()->updateOrCreate([], ['type' => $data['type'], 'fixed_paise' => $data['fixed_paise'], 'percentage_basis_points' => $data['percentage_basis_points']]);
        if ($provider->code === 'delhivery' && $provider->recorded_master_wallet_paise !== null && $provider->recorded_master_wallet_paise < $provider->master_wallet_alert_paise && ($oldBalance === null || $oldBalance >= $oldThreshold)) {
            User::where('role', 'super_admin')->each(fn (User $admin) => $admin->notify(new MasterWalletLow($provider->name, $provider->recorded_master_wallet_paise, $provider->master_wallet_alert_paise)));
        }
        $after = $provider->fresh()->only(['name', 'client_name', 'enabled', 'environment', 'master_wallet_alert_paise', 'recorded_master_wallet_paise']);
        $after['commission'] = $provider->commission()->first()?->only(['type', 'fixed_paise', 'percentage_basis_points']);
        AuditLog::create(['actor_id' => $request->user()->id, 'action' => 'provider.settings_updated', 'subject_type' => CourierProvider::class, 'subject_id' => $provider->id, 'metadata' => ['before' => $before, 'after' => $after, 'token_rotated' => ! empty($data['api_token'])]]);

        return back()->with('status', 'Provider settings saved.');
    }

    public function testProvider(CourierProvider $provider, DelhiveryProvider $delhivery)
    {
        if ($provider->code !== 'delhivery') {
            abort(404);
        }

        if (! $provider->api_token) {
            return back()->with('error', 'Connection test failed: save a Delhivery API token first.');
        }

        try {
            $result = $delhivery->verifyConnection($provider);
            $provider->update(['connection_status' => 'connected']);
        } catch (Throwable $exception) {
            $provider->update(['connection_status' => 'not_connected']);

            return back()->with('error', 'Connection test failed: Delhivery did not return a valid read-only authentication, serviceability, and rate response.');
        }

        $serviceability = $result['serviceable'] ? 'serviceable' : 'not serviceable';
        $rate = number_format($result['rate_paise'] / 100, 2);

        return back()->with('status', "Delhivery connection verified. Pincode {$result['pincode']} is {$serviceability}; estimated rate for {$result['weight_grams']} g is ₹{$rate}. Live mutations remain disabled.");
    }

    public function commissions()
    {
        return view('admin.commissions', ['providers' => CourierProvider::with('commission')->get()]);
    }

    public function quote(Request $request, CommissionCalculator $calculator)
    {
        DisplayAmount::read($request, 'base_rupees', 'base_paise', ['max:1000000']);
        $data = $request->validate(['provider_id' => 'required|integer|exists:courier_providers,id', 'base_paise' => 'required|integer|min:0|max:100000000']);
        $provider = CourierProvider::findOrFail($data['provider_id']);

        return view('admin.commissions', ['providers' => CourierProvider::with('commission')->get(), 'quote' => $calculator->quote($provider, (int) $data['base_paise']), 'quotedProvider' => $provider]);
    }

    public function business()
    {
        return view('admin.settings', ['settings' => array_replace(config('public'), SystemSetting::pluck('value', 'key')->all())]);
    }

    public function saveBusiness(Request $request)
    {
        DisplayAmount::read($request, 'minimum_recharge_rupees', 'minimum_recharge_paise', ['min:500']);
        DisplayAmount::read($request, 'security_hold_rupees', 'security_hold_paise', ['min:300']);
        $policyRules = [];
        foreach (array_keys(PublicController::POLICIES) as $slug) {
            $policyRules[$slug.'_format'] = 'sometimes|required|in:text,html';
            $policyRules[$slug.'_status'] = 'sometimes|required|in:draft,final';
        }
        $data = $request->validate($policyRules + ['public_brand' => 'sometimes|required|string|max:100', 'public_email' => 'sometimes|required|email|max:254', 'public_address' => 'sometimes|required|string|max:500', 'public_phone' => ['nullable', 'regex:/^\+?[0-9]{10,15}$/'], 'public_whatsapp' => ['nullable', 'regex:/^[0-9]{10,15}$/'], 'privacy-policy' => 'nullable|string|max:20000', 'terms-and-conditions' => 'nullable|string|max:20000', 'refund-cancellation-policy' => 'nullable|string|max:20000', 'app_name' => 'required|string|max:100', 'minimum_recharge_paise' => 'required|integer|min:50000', 'security_hold_paise' => 'required|integer|min:30000']);
        $before = SystemSetting::whereIn('key', array_keys($data))->pluck('value', 'key')->all();
        foreach ($data as $key => $value) {
            SystemSetting::updateOrCreate(['key' => $key], ['value' => $value ?? '']);
        }
        AuditLog::create(['actor_id' => $request->user()->id, 'action' => 'business.settings_updated', 'metadata' => ['before' => $before, 'after' => $data]]);

        return back()->with('status', 'Business settings saved.');
    }
}
