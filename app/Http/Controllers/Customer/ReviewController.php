<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;

use App\Models\Order;
use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReviewController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        return view('customer.reviews.index', [
            'reviews' => Review::where('user_id', $user->id)->with('order')->latest()->get(),
            'orders' => $this->reviewableOrders($user->id)->get(),
            'displayName' => Review::displayNameFor($user),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'order_id' => ['required', 'integer', Rule::in($this->reviewableOrders($user->id)->pluck('id')->all())],
            'rating' => ['required', 'integer', 'between:1,5'],
            'body' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'order_id.in' => 'Choose one of your completed orders that you have not reviewed yet.',
        ]);

        $order = Order::findOrFail($data['order_id']);

        Review::create([
            'user_id' => $user->id,
            'order_id' => $order->id,
            'display_name' => Review::displayNameFor($user),
            'rating' => $data['rating'],
            'body' => trim($data['body']),
            'service_label' => $order->type === 'virtual_number' ? 'SMS verification number' : 'Social media service',
            'status' => Review::STATUS_PENDING,
        ]);

        return redirect()->route('dashboard.reviews.index')->with('status', 'Thank you! Your review will appear on the website after our team approves it.');
    }

    private function reviewableOrders(int $userId)
    {
        return Order::where('user_id', $userId)
            ->whereIn('status', Review::REVIEWABLE_ORDER_STATUSES)
            ->whereNotIn('id', Review::whereNotNull('order_id')->select('order_id'))
            ->latest('id');
    }
}
