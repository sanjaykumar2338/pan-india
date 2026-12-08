<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProviderSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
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
