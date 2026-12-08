<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegisterAgentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255', 'shop_name' => 'required|string|max:255', 'email' => 'required|email|max:255|unique:users,email',
            'mobile' => 'required|regex:/^[0-9]{10}$/|unique:users,mobile', 'shop_address' => 'required|string|max:2000',
            'city' => 'required|string|max:100', 'state' => 'required|string|max:100', 'pincode' => 'required|regex:/^[1-9][0-9]{5}$/',
            'identity_proof' => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120', 'address_proof' => 'required|file|mimes:jpg,jpeg,png,pdf|max:5120',
            'shop_photograph' => 'required|file|mimes:jpg,jpeg,png|max:5120', 'password' => 'required|string|min:12|confirmed',
        ];
    }
}
