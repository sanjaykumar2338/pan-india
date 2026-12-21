<?php

namespace App\Services\Courier;

use App\Jobs\UpdateDelhiveryWarehouse;
use App\Models\AuditLog;
use App\Models\CourierPickupLocation;
use App\Models\PickupLocationChange;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PickupLocationChangeService
{
    public function __construct(private DelhiveryProvider $delhivery) {}

    public function submit(User $agent, CourierPickupLocation $location, array $details): PickupLocationChange
    {
        return DB::transaction(function () use ($agent, $location, $details) {
            $locked = CourierPickupLocation::whereKey($location->id)->lockForUpdate()->firstOrFail();
            abort_unless($agent->isActiveAgent() && $locked->user_id === $agent->id, 403);
            if ($locked->status !== 'registered' || ! $locked->external_id || $locked->provider->code !== 'delhivery') {
                throw ValidationException::withMessages(['shop' => 'Ask Super Admin to complete or reconcile this shop registration before requesting changes.']);
            }
            if (PickupLocationChange::where('active_location_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['shop' => 'This shop already has an open change request. Wait for review or reconciliation.']);
            }
            $previous = $locked->only(['address', 'phone', 'pincode']);
            if ($previous === $details) {
                throw ValidationException::withMessages(['shop' => 'Change at least one shop detail before submitting.']);
            }
            $change = PickupLocationChange::create([
                'courier_pickup_location_id' => $locked->id, 'active_location_id' => $locked->id,
                'requested_by' => $agent->id, 'warehouse_name' => $locked->external_id,
                'provider_environment' => $locked->provider->environment,
                'previous_details' => $previous, 'proposed_details' => $details, 'status' => 'pending',
            ]);
            $this->audit($change, 'submitted', $agent->id);
            return $change;
        });
    }

    public function review(PickupLocationChange $change, User $admin, string $decision, ?string $note): void
    {
        abort_unless($admin->role === 'super_admin', 403);
        DB::transaction(function () use ($change, $admin, $decision, $note) {
            $locked = PickupLocationChange::whereKey($change->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['shop' => 'This request has already been reviewed.']);
            }
            $locked->update(['status' => $decision === 'approve' ? 'queued' : 'rejected',
                'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'review_note' => $note,
                'active_location_id' => $decision === 'approve' ? $locked->courier_pickup_location_id : null,
                'completed_at' => $decision === 'approve' ? null : now()]);
            $this->audit($locked, $decision === 'approve' ? 'approved' : 'rejected', $admin->id);
            if ($decision === 'approve') {
                UpdateDelhiveryWarehouse::dispatch($locked->id)->onConnection('database')->beforeCommit();
            }
        });
    }

    public function synchronize(int $id): void
    {
        $claimed = DB::transaction(function () use ($id) {
            $change = PickupLocationChange::whereKey($id)->lockForUpdate()->first();
            if (! $change || $change->status !== 'queued') {
                return null;
            }
            $location = CourierPickupLocation::whereKey($change->courier_pickup_location_id)->lockForUpdate()->firstOrFail();
            if (! $this->unchanged($change, $location) || ! $location->user?->isActiveAgent()) {
                $this->needsReconciliation($change, 'The registered details, owner status or courier environment changed. Verify the existing warehouse manually.');
                return null;
            }
            if (! config('services.delhivery.mutations_enabled') || ! config('services.delhivery.warehouse_updates_enabled')
                || ! $location->provider->enabled || ! $location->provider->api_token) {
                $this->needsReconciliation($change, 'Warehouse synchronization is disabled or unsupported for this account. Complete the approved update with Delhivery and reconcile manually.');
                return null;
            }
            $change->update(['status' => 'syncing', 'sync_started_at' => now()]);
            $this->audit($change, 'sync_started');
            return [$change, $location];
        });
        if (! $claimed) {
            return;
        }
        [$change, $location] = $claimed;
        try {
            $result = $this->delhivery->updatePickup($location->provider, $location, $change->proposed_details);
        } catch (\Throwable $exception) {
            $result = ['status' => 'uncertain', 'error' => 'Warehouse synchronization was not confirmed. Verify the existing warehouse manually.'];
        }
        DB::transaction(function () use ($change, $result) {
            $locked = PickupLocationChange::whereKey($change->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'syncing') {
                return;
            }
            $location = CourierPickupLocation::whereKey($locked->courier_pickup_location_id)->lockForUpdate()->firstOrFail();
            if ($result['status'] === 'success' && $this->unchanged($locked, $location)) {
                $this->apply($locked, $location, 'applied');
            } else {
                $this->needsReconciliation($locked, $result['error'] ?? 'Registered details changed during synchronization. Verify the warehouse manually.');
            }
        });
    }

    public function reconcile(PickupLocationChange $change, User $admin, string $outcome, string $warehouseName, string $note): void
    {
        abort_unless($admin->role === 'super_admin', 403);
        DB::transaction(function () use ($change, $admin, $outcome, $warehouseName, $note) {
            $locked = PickupLocationChange::whereKey($change->id)->lockForUpdate()->firstOrFail();
            $stale = $locked->status === 'syncing' && $locked->sync_started_at?->lte(now()->subMinutes(2));
            if ($locked->status !== 'needs_reconciliation' && ! $stale) {
                throw ValidationException::withMessages(['shop' => 'Only failed, unsupported or interrupted synchronizations can be reconciled.']);
            }
            if ($warehouseName !== $locked->warehouse_name) {
                throw ValidationException::withMessages(['warehouse_name' => 'Confirm the exact existing warehouse name. Creating or linking a different warehouse is not allowed here.']);
            }
            $location = CourierPickupLocation::whereKey($locked->courier_pickup_location_id)->lockForUpdate()->firstOrFail();
            if (! $this->unchanged($locked, $location)) {
                throw ValidationException::withMessages(['shop' => 'The registered details or courier environment changed. Restore the original account/details before reconciling this request.']);
            }
            $locked->update(['review_note' => $note]);
            if ($outcome === 'updated') {
                $this->apply($locked, $location, 'reconciled');
            } else {
                $locked->update(['status' => 'closed_unchanged', 'active_location_id' => null, 'completed_at' => now(), 'last_error' => null]);
            }
            $this->audit($locked, 'manually_'.$outcome, $admin->id);
        });
    }

    private function unchanged(PickupLocationChange $change, CourierPickupLocation $location): bool
    {
        return $location->status === 'registered' && $location->external_id === $change->warehouse_name
            && $location->user_id === $change->requested_by && $location->provider->code === 'delhivery'
            && $location->provider->environment === $change->provider_environment
            && $location->only(['address', 'phone', 'pincode']) === $change->previous_details;
    }

    private function apply(PickupLocationChange $change, CourierPickupLocation $location, string $status): void
    {
        // The pickup contact is separate from the agent's login/account mobile.
        $location->update($change->proposed_details);
        $location->user?->profile?->update(['shop_address' => $change->proposed_details['address'], 'pincode' => $change->proposed_details['pincode']]);
        $change->update(['status' => $status, 'active_location_id' => null, 'completed_at' => now(), 'last_error' => null]);
        $this->audit($change, $status);
    }

    private function needsReconciliation(PickupLocationChange $change, string $message): void
    {
        $change->update(['status' => 'needs_reconciliation', 'last_error' => $message]);
        $this->audit($change, 'needs_reconciliation');
    }

    private function audit(PickupLocationChange $change, string $event, ?int $actorId = null): void
    {
        AuditLog::create(['actor_id' => $actorId, 'action' => 'pickup_change.'.$event,
            'subject_type' => PickupLocationChange::class, 'subject_id' => $change->id,
            'metadata' => ['location_id' => $change->courier_pickup_location_id, 'status' => $change->status, 'note' => $change->review_note]]);
    }
}
