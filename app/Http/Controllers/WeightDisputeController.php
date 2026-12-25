<?php

namespace App\Http\Controllers;

use App\Http\Support\DisplayAmount;
use App\Models\Shipment;
use App\Models\User;
use App\Models\WeightDispute;
use App\Notifications\WeightDisputeNotice;
use App\Services\Wallet\WeightDisputeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class WeightDisputeController extends Controller
{
    public function store(Request $request, Shipment $shipment, WeightDisputeService $service)
    {
        DisplayAmount::read($request, 'amount_rupees', 'amount_paise', ['min:0.01', 'max:1000000']);
        $data = $request->validate(['reference' => 'required|string|max:100', 'revised_weight_grams' => 'required|integer|min:1|max:30000', 'amount_paise' => 'required|integer|min:1|max:100000000', 'reason' => 'required|string|max:1000']);
        $dispute = $service->record($shipment, $data['reference'], (int) $data['amount_paise'], $data['reason'], $request->user()->id, (int) $data['revised_weight_grams']);
        $dispute->shipment->user->notify(new WeightDisputeNotice($dispute->reference, 'awaiting your response'));
        return back()->with('status', 'Weight charge held. The agent can accept or dispute it.');
    }

    public function storeByAwb(Request $request, WeightDisputeService $service)
    {
        $data = $request->validate(['awb' => 'required|string|max:100']);
        $shipment = Shipment::where('tracking_number', $data['awb'])->firstOrFail();
        return $this->store($request, $shipment, $service);
    }

    public function agentAction(Request $request, WeightDispute $dispute, WeightDisputeService $service)
    {
        abort_unless($dispute->shipment->user_id === $request->user()->id, 403);
        $data = $request->validate(['action' => 'required|in:accept,dispute', 'comment' => 'required_if:action,dispute|nullable|string|max:2000', 'proof' => 'required_if:action,dispute|nullable|image|mimes:jpeg,png,webp|max:5120']);
        $path = isset($data['proof']) ? $data['proof']->store('weight-disputes', 'local') : null;
        try {
            $updated = $service->agentAction($dispute, $request->user()->id, $data['action'], $data['comment'] ?? null, $path);
        } catch (\Throwable $exception) {
            if ($path) Storage::disk('local')->delete($path);
            throw $exception;
        }
        User::where('role', 'super_admin')->get()->each(fn (User $admin) => $admin->notify(new WeightDisputeNotice($updated->reference, $updated->status)));
        return back()->with('status', 'Weight adjustment '.$updated->status.'.');
    }

    public function review(Request $request, WeightDispute $dispute, WeightDisputeService $service)
    {
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'reason' => 'required|string|max:1000']);
        $updated = $service->review($dispute, $request->user()->id, $data['decision'], $data['reason']);
        $updated->shipment->user->notify(new WeightDisputeNotice($updated->reference, $updated->status));
        return back()->with('status', 'Weight dispute '.$updated->status.'.');
    }

    public function proof(Request $request, WeightDispute $dispute)
    {
        abort_unless($request->user()->role === 'super_admin' || $dispute->shipment->user_id === $request->user()->id, 403);
        abort_unless($dispute->proof_path && Storage::disk('local')->exists($dispute->proof_path), 404);
        return Storage::disk('local')->download($dispute->proof_path);
    }
}
