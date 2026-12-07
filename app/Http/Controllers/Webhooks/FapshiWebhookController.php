<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Payments\FapshiGateway;
use App\Services\Payments\FapshiPaymentConfirmer;
use Illuminate\Http\Request;

class FapshiWebhookController extends Controller
{
    public function handle(Request $request, FapshiGateway $fapshi, FapshiPaymentConfirmer $confirmer)
    {
        $secret = (string) config('fapshi.webhook_secret', '');
        $provided = (string) $request->header('x-wh-secret', '');

        if ($secret === '' || $provided === '' || ! hash_equals($secret, $provided)) {
            return response()->json(['message' => 'Invalid webhook secret.'], 403);
        }

        $transaction = $request->json()->all();
        $transId = $transaction['transId'] ?? null;

        if (! is_string($transId) || $transId === '') {
            return response()->json(['message' => 'Missing transaction id.'], 422);
        }

        $payment = Payment::where('gateway', 'fapshi')->where('reference', $transId)->first();
        $externalId = $transaction['externalId'] ?? null;

        if (! $payment && is_string($externalId) && $externalId !== '') {
            $payment = Payment::where('gateway', 'fapshi')->where('payload->external_id', $externalId)->first();
        }

        if (! $payment) {
            return response()->json(['message' => 'Payment not found.'], 404);
        }

        if ($payment->status === Payment::STATUS_SUCCESS) {
            return response()->json(['message' => 'ok']);
        }

        try {
            $verified = $fapshi->paymentStatus($transId);
        } catch (\Throwable) {
            return response()->json(['message' => 'Status verification unavailable.'], 503);
        }

        if ($confirmer->confirm($payment, $verified) === FapshiPaymentConfirmer::MISMATCH) {
            return response()->json(['message' => 'Payment verification mismatch.'], 422);
        }

        return response()->json(['message' => 'ok']);
    }
}
