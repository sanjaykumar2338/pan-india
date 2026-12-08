<?php

namespace App\Services\Documents;

use App\Services\Courier\CourierManager;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class LabelService
{
    public function __construct(private CourierManager $couriers, private BarcodeService $barcodes, private PdfRenderer $pdf) {}

    public function render(Collection $shipments, string $layout): string
    {
        if (! in_array($layout, ['thermal', 'a4_2', 'a4_4'], true) || $shipments->isEmpty() || $shipments->count() > 50) {
            throw ValidationException::withMessages(['labels' => 'Choose 1 to 50 shipments and a valid layout.']);
        }
        $provider = $this->couriers->active('delhivery');
        $courier = $this->couriers->provider('delhivery');
        $labels = [];
        foreach ($shipments as $shipment) {
            if ($shipment->status !== 'booked' || $shipment->courier_provider_id !== $provider->id || ! $shipment->tracking_number) {
                throw ValidationException::withMessages(['labels' => 'Labels require confirmed Delhivery bookings and AWBs.']);
            }
            $slip = $courier->packingSlip($provider, $shipment->tracking_number);
            $labels[] = ['shipment' => $shipment->loadMissing('user.profile'), 'slip' => $slip, 'barcode' => $this->barcodes->dataUri($shipment->tracking_number)];
        }

        return $this->pdf->render('pdf.labels', ['labels' => $labels, 'layout' => $layout], $layout === 'thermal' ? 'thermal' : 'a4');
    }
}
