<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PickupLocationChange extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['previous_details' => 'array', 'proposed_details' => 'array', 'reviewed_at' => 'datetime', 'sync_started_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function location()
    {
        return $this->belongsTo(CourierPickupLocation::class, 'courier_pickup_location_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
