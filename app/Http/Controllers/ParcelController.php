<?php

namespace App\Http\Controllers;

use App\Models\InwardParcel;
use App\Models\ParcelHandover;
use App\Models\PickupRequest;
use App\Services\ParcelOperations;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ParcelController extends Controller
{
    public function inward(Request $request)
    {
        $data = $request->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:received,sorted,ready_for_collection,delivered,returned', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $query = InwardParcel::with('user');
        if (! $request->user()->isAdmin()) {
            $query->where('user_id', $request->user()->id);
        }
        if (! empty($data['q'])) {
            $query->where(fn ($q) => $q->where('awb', 'like', '%'.$data['q'].'%')->orWhere('sender_name', 'like', '%'.$data['q'].'%')->orWhere('receiver_name', 'like', '%'.$data['q'].'%'));
        }
        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }
        if (! empty($data['from'])) {
            $query->whereDate('received_date', '>=', $data['from']);
        }
        if (! empty($data['to'])) {
            $query->whereDate('received_date', '<=', $data['to']);
        }

        return view('parcels.inward', ['parcels' => $query->latest()->paginate(20)->withQueryString(), 'admin' => $request->user()->isAdmin(), 'filters' => $data]);
    }

    public function storeInward(Request $request, ParcelOperations $operations)
    {
        $data = $request->validate(['awb' => 'required|string|max:40', 'sender_name' => 'required|string|max:100', 'sender_mobile' => 'nullable|string|max:20', 'receiver_name' => 'required|string|max:100', 'receiver_mobile' => 'nullable|string|max:20', 'receiver_address' => 'nullable|string|max:500', 'weight_grams' => 'required|integer|min:1|max:100000', 'received_date' => 'required|date_format:Y-m-d|before_or_equal:today']);
        $awb = $operations->parseAwbs($data['awb']);
        if (count($awb) !== 1) {
            throw ValidationException::withMessages(['awb' => 'Enter one barcode.']);
        }
        $data['awb'] = $awb[0];
        $data['user_id'] = $request->user()->id;
        if (InwardParcel::where('user_id', $data['user_id'])->where('awb', $data['awb'])->exists()) {
            throw ValidationException::withMessages(['awb' => 'This parcel was already received.']);
        }
        InwardParcel::create($data);

        return back()->with('status', 'Incoming parcel recorded.');
    }

    public function updateInward(Request $request, InwardParcel $parcel)
    {
        abort_unless($request->user()->isAdmin() || $parcel->user_id === $request->user()->id, 403);
        $data = $request->validate(['status' => 'required|in:received,sorted,ready_for_collection,delivered,returned']);
        $parcel->update($data);

        return back()->with('status', 'Parcel status updated.');
    }

    public function outward(Request $request)
    {
        $data = $request->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:handed_over,collected,disputed', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $query = ParcelHandover::with(['shipment', 'pickupRequest', 'user']);
        if (! $request->user()->isAdmin()) {
            $query->where('user_id', $request->user()->id);
        }
        if (! empty($data['q'])) {
            $query->where('awb', 'like', '%'.$data['q'].'%');
        }
        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }
        if (! empty($data['from'])) {
            $query->whereDate('handed_at', '>=', $data['from']);
        }
        if (! empty($data['to'])) {
            $query->whereDate('handed_at', '<=', $data['to']);
        }

        return view('parcels.outward', ['handovers' => $query->latest()->paginate(20)->withQueryString(), 'admin' => $request->user()->isAdmin(), 'filters' => $data, 'pickups' => $request->user()->isAdmin() ? collect() : PickupRequest::where('user_id', $request->user()->id)->where('status', 'scheduled')->latest()->get()]);
    }

    public function storeOutward(Request $request, ParcelOperations $operations)
    {
        $data = $request->validate(['pickup_request_id' => 'required|integer|exists:pickup_requests,id', 'awbs' => 'required|string|max:5000']);
        $pickup = PickupRequest::where('user_id', $request->user()->id)->findOrFail($data['pickup_request_id']);
        $count = $operations->handover($request->user(), $pickup, $data['awbs']);

        return back()->with('status', $count.' parcel(s) recorded for handover.');
    }

    public function updateOutward(Request $request, ParcelHandover $handover)
    {
        abort_unless($request->user()->isAdmin() || $handover->user_id === $request->user()->id, 403);
        $data = $request->validate(['status' => 'required|in:handed_over,collected,disputed']);
        $handover->update($data);

        return back()->with('status', 'Handover status updated.');
    }
}
