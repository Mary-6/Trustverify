<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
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

        $summary = [
            'pending' => Payment::where('status', Payment::STATUS_PENDING)->count(),
            'success_today' => (float) Payment::where('status', Payment::STATUS_SUCCESS)->where('verified_at', '>=', now()->startOfDay())->sum('amount'),
            'last_confirmed' => Payment::where('status', Payment::STATUS_SUCCESS)->max('verified_at'),
        ];

        return view('admin.payments.index', compact('payments', 'summary'));
    }
}
