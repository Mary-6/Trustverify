<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Payments\FapshiPaymentConfirmer;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function index(Request $request)
    {
        $payments = Payment::with(['user', 'wallet'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.payments.index', compact('payments'));
    }

    public function verify(Request $request, Payment $payment, FapshiPaymentConfirmer $confirmer)
    {
        abort_unless($payment->status === Payment::STATUS_PENDING, 422, 'Only pending payments can be verified.');
        abort_unless($payment->gateway === 'fapshi', 422, 'Manual payment verification is disabled. Only Fapshi payments can be synced.');
        abort_unless($payment->reference, 422, 'Fapshi payment has no transaction reference.');

        return match ($confirmer->confirm($payment, null, $request->user()->id)) {
            FapshiPaymentConfirmer::CREDITED, FapshiPaymentConfirmer::ALREADY_CREDITED => back()->with('status', 'Fapshi payment verified and wallet credited.'),
            FapshiPaymentConfirmer::FAILED => back()->with('status', 'Fapshi payment marked as failed.'),
            FapshiPaymentConfirmer::MISMATCH => abort(422, 'Fapshi payment amount or reference mismatch.'),
            FapshiPaymentConfirmer::UNAVAILABLE => abort(503, 'Fapshi status check is unavailable. Try again shortly.'),
            default => abort(422, 'Fapshi payment is not successful yet.'),
        };
    }

    public function reject(Request $request, Payment $payment)
    {
        abort_unless($payment->status === Payment::STATUS_PENDING, 422, 'Only pending payments can be rejected.');
        abort_unless($payment->gateway !== 'fapshi', 422, 'Fapshi payments are updated by webhook/status sync only.');

        $payment->forceFill(['status' => Payment::STATUS_FAILED])->save();

        return back()->with('status', 'Payment rejected.');
    }
}
