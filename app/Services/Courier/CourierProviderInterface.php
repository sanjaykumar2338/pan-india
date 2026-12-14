<?php

namespace App\Services\Courier;

use App\Models\CourierPickupLocation;
use App\Models\CourierProvider;
use App\Models\Shipment;
use App\Models\User;

interface CourierProviderInterface
{
    public function code(): string;

    public function supportsLiveBooking(): bool;

    public function serviceable(CourierProvider $provider, string $pin): bool;

    public function estimate(CourierProvider $provider, string $origin, string $destination, int $weightGrams): int;

    public function registerPickup(CourierProvider $provider, User $agent, string $warehouseName): array;

    public function createShipment(CourierProvider $provider, Shipment $shipment, CourierPickupLocation $pickup): array;

    public function cancelShipment(CourierProvider $provider, Shipment $shipment): array;

    public function packingSlip(CourierProvider $provider, string $awb): array;

    public function createPickup(CourierProvider $provider, CourierPickupLocation $pickup, string $date, string $time, int $count): array;
}
