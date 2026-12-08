<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParcelHandover extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['handed_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function shipment()
    {
        return $this->belongsTo(Shipment::class);
    }

    public function pickupRequest()
    {
        return $this->belongsTo(PickupRequest::class);
    }
}
