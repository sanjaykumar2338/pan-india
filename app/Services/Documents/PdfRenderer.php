<?php

namespace App\Services\Documents;

use Dompdf\Dompdf;
use Dompdf\Options;

class PdfRenderer
{
    public function render(string $view, array $data, string $paper = 'a4'): string
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->setPaper($paper === 'thermal' ? [0, 0, 288, 432] : 'A4');
        $pdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $pdf->render();

        return $pdf->output();
    }

    public function response(string $bytes, string $filename)
    {
        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.preg_replace('/[^A-Za-z0-9._-]/', '_', $filename).'"', 'X-Content-Type-Options' => 'nosniff']);
    }
}
