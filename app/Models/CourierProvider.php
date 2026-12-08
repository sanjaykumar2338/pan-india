<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CourierProvider extends Model
{
    protected $table = 'courier_providers';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'api_token' => 'encrypted'];
    }

    public function commission()
    {
        return $this->hasOne(CommissionSetting::class);
    }
}
