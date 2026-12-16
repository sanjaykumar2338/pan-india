<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CourierProvider;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Services\Courier\DelhiveryProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class NdrController extends Controller
{
    public function adminNdr(Request $request) { return $this->listing($request, true, 'ndr'); }
    public function adminRto(Request $request) { return $this->listing($request, true, 'rto'); }
    public function agentNdr(Request $request) { return $this->listing($request, false, 'ndr'); }
    public function agentRto(Request $request) { return $this->listing($request, false, 'rto'); }

    public function markNdr(Request $request, Shipment $shipment)
    {
        $data = $request->validate(['failure_reason' => 'required|string|max:255', 'latest_tracking_status' => 'nullable|string|max:100', 'delivery_remarks' => 'nullable|string|max:1000']);
        $shipment->update($data + ['ndr_status' => $shipment->ndr_status ?? 'open']);
        ShipmentEvent::create(['shipment_id' => $shipment->id, 'status' => 'ndr', 'description' => trim(($data['failure_reason'] ?? '').' '.($data['delivery_remarks'] ?? '')), 'occurred_at' => now()]);
        $this->audit($request, $shipment, 'shipment.ndr_recorded');

        return back()->with('status', 'NDR recorded for manual follow-up.');
    }

    public function markRto(Request $request, Shipment $shipment)
    {
        $data = $request->validate(['failure_reason' => 'required|string|max:255', 'delivery_remarks' => 'nullable|string|max:1000']);
        $shipment->update($data + ['rto_status' => $shipment->rto_status ?? 'initiated']);
        ShipmentEvent::create(['shipment_id' => $shipment->id, 'status' => 'rto', 'description' => trim(($data['failure_reason'] ?? '').' '.($data['delivery_remarks'] ?? '')), 'occurred_at' => now()]);
        $this->audit($request, $shipment, 'shipment.rto_recorded');

        return back()->with('status', 'RTO recorded for manual follow-up.');
    }

    public function reattempt(Request $request, Shipment $shipment, DelhiveryProvider $courier)
    {
        abort_unless($request->user()->isAdmin() || $shipment->user_id === $request->user()->id, 403);
        if ($shipment->ndr_status !== 'open') {
            throw ValidationException::withMessages(['ndr' => 'Only open NDR shipments can request a re-attempt.']);
        }
        if ($shipment->reattempt_requested_at) {
            throw ValidationException::withMessages(['ndr' => 'A re-attempt request already exists.']);
        }
        $provider = CourierProvider::where('code', 'delhivery')->whereNotNull('api_token')->firstOrFail();
        $reference = 'MANUAL-'.strtoupper(Str::random(10));
        if (config('services.delhivery.mutations_enabled')) {
            $track = $courier->track($provider, $shipment->tracking_number);
            $reference = $courier->requestNdrReattempt($provider, $shipment->tracking_number, $track['status_code'])['reference'];
        }
        $shipment->update(['ndr_status' => 'reattempt_requested', 'reattempt_requested_at' => now(), 'reattempt_reference' => $reference, 'delivery_remarks' => trim(($shipment->delivery_remarks ?? '').' Re-attempt submitted for manual Delhivery processing.')]);
        ShipmentEvent::create(['shipment_id' => $shipment->id, 'status' => 'reattempt_requested', 'description' => 'Re-attempt reference: '.$reference, 'occurred_at' => now()]);
        $this->audit($request, $shipment, 'shipment.ndr_reattempt_requested', ['reference' => $reference, 'external_call' => (bool) config('services.delhivery.mutations_enabled')]);

        return back()->with('status', config('services.delhivery.mutations_enabled') ? 'Delhivery re-attempt request accepted for asynchronous processing.' : 'Re-attempt recorded as a manual Delhivery action; no courier API call was made.');
    }

    public function syncTracking(Request $request, Shipment $shipment, DelhiveryProvider $courier)
    {
        abort_unless($request->user()->isAdmin() || $shipment->user_id === $request->user()->id, 403);
        if (! $shipment->tracking_number) {
            throw ValidationException::withMessages(['tracking' => 'This shipment has no AWB to track.']);
        }

        $provider = CourierProvider::where('id', $shipment->courier_provider_id)
            ->where('code', 'delhivery')
            ->whereNotNull('api_token')
            ->firstOrFail();
        $track = $courier->track($provider, $shipment->tracking_number);
        $status = trim(implode(' · ', array_filter([$track['status'], $track['status_code']])));
        $normalized = strtolower($status.' '.$track['remarks']);
        $updates = [
            'latest_tracking_status' => mb_substr($status ?: 'Tracking response received', 0, 100),
            'delivery_remarks' => $track['remarks'] ?: $shipment->delivery_remarks,
        ];

        if (preg_match('/\brto\b|return to origin|returned to sender|return initiated/i', $normalized)) {
            $updates['rto_status'] = $shipment->rto_status ?: 'initiated';
        } elseif (preg_match('/\bndr\b|undeliver|delivery failed|attempt failed|consignee unavailable|customer unavailable/i', $normalized)) {
            $updates['ndr_status'] = $shipment->ndr_status ?: 'open';
        }

        $changed = $shipment->latest_tracking_status !== $updates['latest_tracking_status']
            || $shipment->delivery_remarks !== $updates['delivery_remarks']
            || ($updates['ndr_status'] ?? $shipment->ndr_status) !== $shipment->ndr_status
            || ($updates['rto_status'] ?? $shipment->rto_status) !== $shipment->rto_status;
        $shipment->update($updates);

        if ($changed) {
            ShipmentEvent::create([
                'shipment_id' => $shipment->id,
                'status' => $updates['rto_status'] ?? ($updates['ndr_status'] ?? 'tracking'),
                'description' => trim($status.' '.($track['remarks'] ?? '')),
                'occurred_at' => now(),
            ]);
        }

        return back()->with('status', 'Tracking refreshed from Delhivery. NDR/RTO status updated when the response matched a supported failure status.');
    }

    private function listing(Request $request, bool $admin, string $type)
    {
        $statusColumn = $type === 'ndr' ? 'ndr_status' : 'rto_status';
        $query = Shipment::with(['user.profile', 'events' => fn ($events) => $events->latest('occurred_at')])
            ->whereNotNull($statusColumn);

        if (! $admin) {
            $query->where('user_id', $request->user()->id);
        }

        $query->when($request->filled('awb'), fn ($query) => $query->where('tracking_number', 'like', '%'.trim((string) $request->input('awb')).'%'));
        $query->when($request->filled('agent_id') && $admin, fn ($query) => $query->where('user_id', $request->integer('agent_id')));
        $query->when($request->filled('status'), fn ($query) => $query->where($statusColumn, $request->input('status')));

        return view('admin.ndr', [
            'shipments' => $query->latest()->paginate(20)->withQueryString(),
            'admin' => $admin,
            'title' => $admin ? ucfirst($type).' management' : 'My '.strtoupper($type).' shipments',
            'type' => $type,
            'agents' => $admin ? \App\Models\User::where('role', 'agent')->where('status', 'active')->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    private function audit(Request $request, Shipment $shipment, string $action, array $metadata = []): void
    {
        AuditLog::create(['actor_id' => $request->user()->id, 'action' => $action, 'subject_type' => Shipment::class, 'subject_id' => $shipment->id, 'ip_address' => $request->ip(), 'metadata' => $metadata + ['awb' => $shipment->tracking_number]]);
    }
}
