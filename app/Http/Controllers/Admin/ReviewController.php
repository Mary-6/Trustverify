<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function index(Request $request)
    {
        $status = in_array($request->query('status'), Review::STATUSES, true) ? $request->query('status') : null;

        return view('admin.reviews.index', [
            'reviews' => Review::with(['user', 'order'])
                ->when($status, fn ($q) => $q->where('status', $status))
                ->latest()
                ->paginate(25)
                ->withQueryString(),
            'status' => $status,
            'counts' => Review::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function update(Request $request, Review $review)
    {
        $data = $request->validate(['status' => ['required', 'in:approved,rejected,hidden']]);

        $review->forceFill([
            'status' => $data['status'],
            'moderated_by' => $request->user()->id,
            'moderated_at' => now(),
        ])->save();

        return back()->with('status', 'Review '.$data['status'].'.');
    }

    public function destroy(Review $review)
    {
        $review->delete();

        return back()->with('status', 'Review removed.');
    }
}
