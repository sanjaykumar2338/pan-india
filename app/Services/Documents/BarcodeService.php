<?php

namespace App\Services\Documents;

use Illuminate\Validation\ValidationException;
use Picqer\Barcode\BarcodeGeneratorSVG;

class BarcodeService
{
    public function dataUri(string $awb): string
    {
        if (! preg_match('/^[A-Za-z0-9-]{6,40}$/', $awb)) {
            throw ValidationException::withMessages(['awb' => 'Invalid barcode.']);
        }
        $generator = new BarcodeGeneratorSVG;

        return 'data:image/svg+xml;base64,'.base64_encode($generator->getBarcode($awb, $generator::TYPE_CODE_128, 2, 60));
    }
}
