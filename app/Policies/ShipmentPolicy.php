<?php

namespace App\Policies;

use App\Models\Shipment;
use App\Models\User;

class ShipmentPolicy
{
    public function view(User $user, Shipment $shipment): bool
    {
        return $user->isAdmin() || ($user->isActiveAgent() && $user->id === $shipment->user_id);
    }
}
