<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProviderSettingsRequest;
use App\Models\AuditLog;
use App\Models\CourierProvider;
use App\Models\SystemSetting;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function providers()
    {
        return view('admin.providers', ['providers' => CourierProvider::with('commission')->get()]);
    }

    public function provider(ProviderSettingsRequest $request, CourierProvider $provider)
    {
        $data = $request->validated();
        $provider->update(array_filter(['name' => $data['name'], 'enabled' => $request->boolean('enabled'), 'environment' => $data['environment'], 'master_wallet_alert_paise' => $data['master_wallet_alert_paise'], 'api_token' => $data['api_token'] ?? null], fn ($v) => $v !== null));
        $provider->commission()->updateOrCreate([], ['type' => $data['type'], 'fixed_paise' => $data['fixed_paise'], 'percentage_basis_points' => $data['percentage_basis_points']]);
        AuditLog::create(['actor_id' => $request->user()->id, 'action' => 'provider.settings_updated', 'subject_type' => CourierProvider::class, 'subject_id' => $provider->id]);

        return back()->with('status', 'Provider settings saved.');
    }

    public function business()
    {
        return view('admin.settings', ['settings' => SystemSetting::pluck('value', 'key')]);
    }

    public function saveBusiness(Request $request)
    {
        $data = $request->validate(['app_name' => 'required|string|max:100', 'minimum_recharge_paise' => 'required|integer|min:0', 'security_hold_paise' => 'required|integer|min:0']);
        foreach ($data as $key => $value) {
            SystemSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        }AuditLog::create(['actor_id' => $request->user()->id, 'action' => 'business.settings_updated']);

        return back()->with('status', 'Business settings saved.');
    }
}
