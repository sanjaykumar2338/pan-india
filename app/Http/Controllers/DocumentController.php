<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\PickupRequest;
use App\Models\Shipment;
use App\Services\Documents\LabelService;
use App\Services\Documents\PdfRenderer;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DocumentController extends Controller
{
    private function scoped(Request $request)
    {
        $query = Shipment::query();
        if (! $request->user()->isAdmin()) {
            $query->where('user_id', $request->user()->id);
        }

        return $query;
    }

    public function labels(Request $request)
    {
        return view('parcels.labels', ['shipments' => $this->scoped($request)->where('status', 'booked')->whereNotNull('tracking_number')->latest()->paginate(30), 'admin' => $request->user()->isAdmin()]);
    }

    public function label(Request $request, Shipment $shipment, LabelService $labels, PdfRenderer $pdf)
    {
        abort_unless($request->user()->isAdmin() || $shipment->user_id === $request->user()->id, 403);
        $layout = $request->validate(['layout' => 'nullable|in:thermal,a4_2,a4_4'])['layout'] ?? 'thermal';

        return $pdf->response($labels->render(collect([$shipment]), $layout), 'label-'.$shipment->reference.'.pdf');
    }

    public function bulkLabels(Request $request, LabelService $labels, PdfRenderer $pdf)
    {
        $data = $request->validate(['ids' => 'required|array|min:1|max:50', 'ids.*' => 'required|integer|distinct', 'layout' => 'required|in:thermal,a4_2,a4_4']);
        $shipments = $this->scoped($request)->whereIn('id', $data['ids'])->get();
        abort_unless($shipments->count() === count($data['ids']), 404);

        return $pdf->response($labels->render($shipments, $data['layout']), 'shipping-labels.pdf');
    }

    public function retail(Request $request, Shipment $shipment)
    {
        abort_unless($shipment->user_id === $request->user()->id, 403);
        abort_unless($shipment->status === 'booked' && $shipment->tracking_number, 422);
        $data = $request->validate(['retail_rupees' => ['required', 'regex:/^[0-9]{1,7}(?:\.[0-9]{1,2})?$/']]);
        $parts = explode('.', (string) $data['retail_rupees']);
        $paise = (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '0', 2, '0');
        $old = $shipment->retail_charge_paise;
        if ($paise < (int) $shipment->quoted_amount_paise) {
            throw ValidationException::withMessages(['retail_rupees' => 'Final customer price cannot be below the wallet deduction.']);
        }
        $shipment->update(['retail_charge_paise' => $paise, 'agent_commission_paise' => $paise - (int) $shipment->quoted_amount_paise]);
        AuditLog::create(['actor_id' => $request->user()->id, 'action' => 'shipment.retail_charge_updated', 'subject_type' => Shipment::class, 'subject_id' => $shipment->id, 'metadata' => ['from_paise' => $old, 'to_paise' => $paise]]);

        return back()->with('status', 'Retail price saved. Wallet charge is unchanged.');
    }

    public function receipt(Request $request, Shipment $shipment, PdfRenderer $pdf)
    {
        abort_unless($request->user()->isAdmin() || $shipment->user_id === $request->user()->id, 403);
        abort_unless($shipment->status === 'booked' && $shipment->tracking_number, 404);
        $layout = $request->validate(['layout' => 'nullable|in:thermal,a4'])['layout'] ?? 'thermal';
        $bytes = $pdf->render('pdf.receipt', ['shipment' => $shipment->load('user.profile'), 'layout' => $layout, 'retailPaise' => $shipment->retail_charge_paise ?? $shipment->quoted_amount_paise], $layout);

        return $pdf->response($bytes, 'receipt-'.$shipment->reference.'.pdf');
    }

    public function manifest(Request $request, PickupRequest $pickup, PdfRenderer $pdf)
    {
        abort_unless($request->user()->isAdmin() || $pickup->user_id === $request->user()->id, 403);
        $handovers = $pickup->handovers()->with('shipment')->orderBy('id')->get();
        if ($handovers->isEmpty()) {
            throw ValidationException::withMessages(['manifest' => 'Record at least one handover before printing a manifest.']);
        }
        $bytes = $pdf->render('pdf.manifest', ['pickup' => $pickup->load('user.profile'), 'handovers' => $handovers]);

        return $pdf->response($bytes, 'manifest-'.$pickup->reference.'.pdf');
    }
}
