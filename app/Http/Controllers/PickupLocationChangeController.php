<?php

namespace App\Http\Controllers;

use App\Models\CourierPickupLocation;
use App\Models\PickupLocationChange;
use App\Services\Courier\PickupLocationChangeService;
use Illuminate\Http\Request;

class PickupLocationChangeController extends Controller
{
    public function agentIndex(Request $request)
    {
        return view('agent.shop-changes', [
            'locations' => CourierPickupLocation::where('user_id', $request->user()->id)->whereHas('provider', fn ($q) => $q->where('code', 'delhivery'))->with('openChange')->get(),
            'changes' => PickupLocationChange::where('requested_by', $request->user()->id)->with('location')->latest('id')->paginate(10),
        ]);
    }

    public function store(Request $request, CourierPickupLocation $location, PickupLocationChangeService $service)
    {
        abort_unless($location->user_id === $request->user()->id, 403);
        $details = $request->validate(['address' => 'required|string|max:500', 'phone' => 'required|regex:/^[6-9][0-9]{9}$/', 'pincode' => 'required|regex:/^[1-9][0-9]{5}$/']);
        $service->submit($request->user(), $location, $details);
        return back()->with('status', 'Shop changes submitted. Super Admin has been notified on the dashboard. Registered details remain in use until approval and confirmed synchronization.');
    }

    public function adminIndex()
    {
        return view('admin.shop-changes', ['changes' => PickupLocationChange::with(['location', 'requester', 'reviewer'])->orderByRaw('CASE WHEN active_location_id IS NOT NULL THEN 0 ELSE 1 END')->latest('id')->paginate(20)]);
    }

    public function review(Request $request, PickupLocationChange $change, PickupLocationChangeService $service)
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'note' => 'nullable|required_if:decision,reject|string|max:500']);
        $service->review($change, $request->user(), $data['decision'], $data['note'] ?? null);
        return back()->with('status', $data['decision'] === 'approve' ? 'Approved and queued for synchronization. Registered details remain unchanged until confirmed.' : 'Shop change request rejected.');
    }

    public function reconcile(Request $request, PickupLocationChange $change, PickupLocationChangeService $service)
    {
        $data = $request->validate(['outcome' => 'required|in:updated,unchanged', 'warehouse_name' => 'required|string|max:255', 'note' => 'required|string|max:500', 'verified' => 'accepted']);
        $service->reconcile($change, $request->user(), $data['outcome'], $data['warehouse_name'], $data['note']);
        return back()->with('status', 'Warehouse update reconciliation recorded.');
    }
}
