<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CourierPickupLocation extends Model
{
    protected $table = 'courier_pickup_locations';

    protected $guarded = [];

    public function openChange()
    {
        return $this->hasOne(PickupLocationChange::class, 'active_location_id');
    }

    public function getRegistrationLabelAttribute(): string
    {
        return match ($this->status) {
            'registered' => 'Registered',
            'failed' => 'Failed',
            'needs_reconciliation' => 'Pending verification',
            default => 'Pending',
        };
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function provider()
    {
        return $this->belongsTo(CourierProvider::class, 'courier_provider_id');
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->name ?: ($this->user?->profile?->shop_name ?: 'Business pickup location');
    }
}
