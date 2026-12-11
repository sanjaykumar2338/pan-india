<?php

namespace App\Http\Requests;

use App\Http\Support\DisplayAmount;
use Illuminate\Foundation\Http\FormRequest;

class ProviderSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        DisplayAmount::read($this, 'fixed_rupees', 'fixed_paise');
        DisplayAmount::read($this, 'commission_percent', 'percentage_basis_points', ['max:100']);
        DisplayAmount::read($this, 'master_wallet_alert_rupees', 'master_wallet_alert_paise');
        DisplayAmount::read($this, 'recorded_master_wallet_rupees', 'recorded_master_wallet_paise', nullable: true);
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:100', 'client_name' => 'nullable|string|max:100', 'enabled' => 'sometimes|boolean', 'api_token' => 'nullable|string|max:4096',
            'environment' => 'required|in:sandbox,production', 'type' => 'required|in:fixed,percentage',
            'fixed_paise' => 'required|integer|min:0', 'percentage_basis_points' => 'required|integer|min:0|max:10000',
            'master_wallet_alert_paise' => 'required|integer|min:0',
            'recorded_master_wallet_paise' => 'nullable|integer|min:0',
        ];
    }
}
