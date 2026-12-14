<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CourierPickupLocation;
use App\Models\PickupRequest;
use App\Models\Shipment;
use App\Services\Courier\BookingService;
use App\Services\Courier\PickupLocationService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DelhiveryAdminController extends Controller
{
    public function locations()
    {
        return view('admin.pickup-locations', ['locations' => CourierPickupLocation::with('user.profile')->latest()->paginate(20)]);
    }

    public function register(CourierPickupLocation $location, PickupLocationService $service)
    {
        $result = $service->register($location);

        return back()->with('status', 'Pickup location status: '.str_replace('_', ' ', $result->status).'.');
    }

    public function resolveLocation(Request $request, CourierPickupLocation $location)
    {
        $data = $request->validate(['outcome' => 'required|in:registered,failed', 'external_id' => 'required_if:outcome,registered|nullable|string|max:100']);
        if ($location->status !== 'needs_reconciliation') {
            throw ValidationException::withMessages(['location' => 'Only uncertain registrations can be resolved.']);
        }
        $location->update(['status' => $data['outcome'], 'external_id' => $data['outcome'] === 'registered' ? $data['external_id'] : null, 'registered_at' => $data['outcome'] === 'registered' ? now() : null, 'last_error' => $data['outcome'] === 'failed' ? 'Confirmed absent; registration can be retried.' : null]);
        AuditLog::create(['actor_id' => $request->user()->id, 'action' => 'pickup_location.reconciled', 'subject_type' => CourierPickupLocation::class, 'subject_id' => $location->id, 'metadata' => ['outcome' => $data['outcome']]]);

        return back()->with('status', 'Pickup location reconciled.');
    }

    public function requests()
    {
        return view('admin.pickup-requests', ['requests' => PickupRequest::with('user')->latest()->paginate(20)]);
    }

    public function resolvePickup(Request $request, PickupRequest $pickup)
    {
        $data = $request->validate(['status' => 'required|in:completed,failed,cancelled']);
        if (! in_array($pickup->status, ['scheduled', 'needs_reconciliation'], true)) {
            throw ValidationException::withMessages(['pickup' => 'Pickup request cannot be resolved.']);
        }
        $pickup->update(['status' => $data['status'], 'active_key' => null]);
        AuditLog::create(['actor_id' => $request->user()->id, 'action' => 'pickup_request.reconciled', 'subject_type' => PickupRequest::class, 'subject_id' => $pickup->id, 'metadata' => ['status' => $data['status']]]);

        return back()->with('status', 'Pickup request resolved.');
    }

    public function reconcileShipment(Request $request, Shipment $shipment, BookingService $bookings)
    {
        $data = $request->validate(['outcome' => 'required|in:booked,failed', 'awb' => 'required_if:outcome,booked|nullable|string|max:100']);
        if ($shipment->status !== 'needs_reconciliation') {
            throw ValidationException::withMessages(['shipment' => 'Only uncertain shipments can be reconciled.']);
        }
        $bookings->settle($shipment, $data['outcome'], $data['awb'] ?? null);
        AuditLog::create(['actor_id' => $request->user()->id, 'action' => 'shipment.reconciled', 'subject_type' => Shipment::class, 'subject_id' => $shipment->id, 'metadata' => ['outcome' => $data['outcome']]]);

        return back()->with('status','Shipment reconciled.');
    }

    public function cancelShipment(Request $request, Shipment $shipment, BookingService $bookings)
    {
        try {
            $bookings->cancel($shipment, $request->user()->id);
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('status', 'Delhivery cancellation confirmed. The courier charge was not automatically refunded.');
    }

    public function reconcileCancellation(Request $request, Shipment $shipment, BookingService $bookings)
    {
        $data = $request->validate(['outcome' => 'required|in:cancelled,booked']);
        $bookings->reconcileCancellation($shipment, $data['outcome'], $request->user()->id);

        return back()->with('status', 'Shipment cancellation reconciled. No wallet refund was applied.');
    }
}
