<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CourierPickupLocation;
use App\Models\CourierProvider;
use App\Models\PickupRequest;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Courier\BookingService;
use App\Services\Courier\PickupLocationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DelhiveryAdminController extends Controller
{
    public function locations()
    {
        return view('admin.pickup-locations', ['missingAgents' => User::where('role', 'agent')->where('status', 'active')->whereNotIn('id', CourierPickupLocation::whereHas('provider', fn ($q) => $q->where('code', 'delhivery'))->where('status', 'registered')->whereNotNull('external_id')->where('external_id', '!=', '')->whereNotNull('user_id')->select('user_id'))->count(), 'locations' => CourierPickupLocation::with('user.profile')->latest()->paginate(20), 'agents' => User::where('role', 'agent')->where('status', 'active')->orderBy('name')->get()]);
    }

    public function syncLocations()
    {
        \Illuminate\Support\Facades\Artisan::call('courier:sync-pickups', ['--queue' => true]);
        return back()->with('status', 'Agent pickup details repaired; approved unregistered shops queued. Failed registrations can be retried individually.');
    }

    private function locationRules(): array
    {
        return ['user_id' => ['nullable', Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', 'agent')->where('status', 'active'))], 'name' => 'required|string|max:100', 'contact_person' => 'required|string|max:100', 'phone' => 'required|regex:/^[6-9][0-9]{9}$/', 'email' => 'required|email|max:255', 'address' => 'required|string|max:500', 'city' => 'required|string|max:100', 'state' => 'required|string|max:100', 'pincode' => 'required|regex:/^[1-9][0-9]{5}$/'];
    }

    public function storeLocation(Request $request)
    {
        $data = $request->validate($this->locationRules());
        $provider = CourierProvider::where('code', 'delhivery')->firstOrFail();
        $duplicate = CourierPickupLocation::where('courier_provider_id', $provider->id)->where('name', $data['name'])->where('pincode', $data['pincode'])->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['name' => 'A pickup location with this name and pincode already exists.']);
        }
        CourierPickupLocation::create($data + ['courier_provider_id' => $provider->id, 'status' => 'not_registered']);

        return redirect()->route('admin.pickup-locations')->with('status', 'Pickup location saved locally.');
    }

    public function updateLocation(Request $request, CourierPickupLocation $location)
    {
        abort_unless(in_array($location->status, ['not_registered', 'failed'], true), 422);
        $data = $request->validate($this->locationRules());
        $duplicate = CourierPickupLocation::where('courier_provider_id', $location->courier_provider_id)->where('name', $data['name'])->where('pincode', $data['pincode'])->where('id', '!=', $location->id)->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['name' => 'A pickup location with this name and pincode already exists.']);
        }
        DB::transaction(function () use ($location, $data) {
            $locked = CourierPickupLocation::whereKey($location->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($locked->status, ['not_registered', 'failed'], true), 422);
            $locked->update($data);
        });

        return redirect()->route('admin.pickup-locations')->with('status', 'Pickup location updated.');
    }

    public function register(CourierPickupLocation $location, PickupLocationService $service)
    {
        $service->queue($location);

        return back()->with('status', 'Registration queued or already processed. Refresh for the result.');
    }

    public function resolveLocation(Request $request, CourierPickupLocation $location)
    {
        $data = $request->validate(['outcome' => 'required|in:registered,failed', 'external_id' => 'required_if:outcome,registered|nullable|string|max:100']);
        DB::transaction(function () use ($location, $data) {
            $locked = CourierPickupLocation::whereKey($location->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['not_registered', 'failed', 'needs_reconciliation'], true)) {
                throw ValidationException::withMessages(['location' => 'Only pending, failed or uncertain registrations can be reconciled.']);
            }
            if ($locked->user_id && ! $locked->user?->isActiveAgent()) {
                throw ValidationException::withMessages(['location' => 'KYC approval is required before linking a warehouse.']);
            }
            $external = trim($data['external_id'] ?? '');
            if ($data['outcome'] === 'registered' && (! $external || CourierPickupLocation::where('courier_provider_id', $locked->courier_provider_id)->where('external_id', $external)->whereKeyNot($locked->id)->exists())) {
                throw ValidationException::withMessages(['external_id' => 'Enter a confirmed warehouse name that is not linked to another location.']);
            }
            $locked->update(['status' => $data['outcome'], 'external_id' => $data['outcome'] === 'registered' ? $external : null,
                'warehouse_name' => $data['outcome'] === 'registered' ? $external : $locked->warehouse_name,
                'registered_at' => $data['outcome'] === 'registered' ? now() : null,
                'last_error' => $data['outcome'] === 'failed' ? 'Confirmed absent in Delhivery One; registration can be retried.' : null]);
        });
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
        $pickup->update(['status' => $data['status'], 'active_key' => null, 'reconciliation_note' => null]);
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

        return back()->with('status', 'Shipment reconciled.');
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
