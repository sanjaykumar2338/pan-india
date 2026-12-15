<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CourierProvider;
use App\Models\Shipment;
use App\Services\Courier\DelhiveryProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class NdrController extends Controller
{
    public function adminNdr() { return view('admin.ndr', ['shipments' => Shipment::with('user.profile')->whereNotNull('ndr_status')->latest()->paginate(20), 'admin' => true, 'title' => 'NDR management']); }
    public function adminRto() { return view('admin.ndr', ['shipments' => Shipment::with('user.profile')->whereNotNull('rto_status')->latest()->paginate(20), 'admin' => true, 'title' => 'RTO management']); }
    public function agentNdr(Request $request) { return view('admin.ndr', ['shipments' => Shipment::where('user_id', $request->user()->id)->whereNotNull('ndr_status')->latest()->paginate(20), 'admin' => false, 'title' => 'My NDR shipments']); }
    public function agentRto(Request $request) { return view('admin.ndr', ['shipments' => Shipment::where('user_id', $request->user()->id)->whereNotNull('rto_status')->latest()->paginate(20), 'admin' => false, 'title' => 'My RTO shipments']); }

    public function markNdr(Request $request, Shipment $shipment)
    {
        $data = $request->validate(['failure_reason' => 'required|string|max:255', 'latest_tracking_status' => 'nullable|string|max:100', 'delivery_remarks' => 'nullable|string|max:1000']);
        $shipment->update($data + ['ndr_status' => $shipment->ndr_status ?? 'open']);
        $this->audit($request, $shipment, 'shipment.ndr_recorded');

        return back()->with('status', 'NDR recorded for manual follow-up.');
    }

    public function markRto(Request $request, Shipment $shipment)
    {
        $data = $request->validate(['failure_reason' => 'required|string|max:255', 'delivery_remarks' => 'nullable|string|max:1000']);
        $shipment->update($data + ['rto_status' => $shipment->rto_status ?? 'initiated']);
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
        $this->audit($request, $shipment, 'shipment.ndr_reattempt_requested', ['reference' => $reference, 'external_call' => (bool) config('services.delhivery.mutations_enabled')]);

        return back()->with('status', config('services.delhivery.mutations_enabled') ? 'Delhivery re-attempt request accepted for asynchronous processing.' : 'Re-attempt recorded as a manual Delhivery action; no courier API call was made.');
    }

    private function audit(Request $request, Shipment $shipment, string $action, array $metadata = []): void
    {
        AuditLog::create(['actor_id' => $request->user()->id, 'action' => $action, 'subject_type' => Shipment::class, 'subject_id' => $shipment->id, 'ip_address' => $request->ip(), 'metadata' => $metadata + ['awb' => $shipment->tracking_number]]);
    }
}
