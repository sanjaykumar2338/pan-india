<?php

namespace App\Http\Controllers;

use App\Models\PaymentTransaction;
use App\Services\Documents\PdfRenderer;
use Illuminate\Http\Request;

class WalletReceiptController extends Controller
{
    public function download(Request $request, PaymentTransaction $payment, PdfRenderer $pdf)
    {
        abort_unless($payment->status === 'completed' && ($request->user()->isAdmin() || $payment->user_id === $request->user()->id), 404);
        $payment->load('user.profile');
        $bytes = $pdf->render('pdf.wallet-receipt', ['payment' => $payment, 'appName' => \App\Models\SystemSetting::where('key', 'app_name')->value('value') ?? 'Courier Portal']);

        return $pdf->response($bytes, 'wallet-receipt-'.$payment->reference.'.pdf');
    }
}
