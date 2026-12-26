<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderDispute;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * In-app dispute / return cases (trust package first batch).
 *
 * Buyer opens a case on a delivered/completed order within the
 * configured window (default 7 days from delivery), the seller
 * responds, and an admin resolves. COD-only: the platform never
 * holds funds, so resolved_refund records the agreed outcome the
 * seller pays back directly — no escrow is claimed anywhere.
 */
class OrderDisputeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = OrderDispute::with('order')->latest();
        if (! $user->isAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->where('buyer_id', $user->id)
                    ->orWhere('seller_id', $user->id);
            });
        }

        return response()->json(
            $query->paginate(min($request->integer('per_page', 20), 100))
        );
    }

    public function store(Request $request, Order $order): JsonResponse
    {
        $user = $request->user();
        if ($order->buyer_id !== $user->id) {
            abort(403, 'Only the buyer can open a dispute on this order.');
        }
        if (! in_array($order->status, ['delivered', 'completed'], true)) {
            throw ValidationException::withMessages([
                'order' => 'A dispute can only be opened after delivery.',
            ]);
        }
        $windowDays = (int) config('marketplace.dispute_window_days', 7);
        if ($order->delivered_at !== null
            && $order->delivered_at->addDays($windowDays)->isPast()) {
            throw ValidationException::withMessages([
                'order' => "The {$windowDays}-day dispute window has closed.",
            ]);
        }
        $alreadyOpen = OrderDispute::where('order_id', $order->id)
            ->whereIn('status', [
                OrderDispute::STATUS_OPEN,
                OrderDispute::STATUS_SELLER_RESPONDED,
            ])
            ->exists();
        if ($alreadyOpen) {
            throw ValidationException::withMessages([
                'order' => 'An open dispute already exists for this order.',
            ]);
        }

        $data = $request->validate([
            'reason' => ['required', Rule::in(OrderDispute::REASONS)],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $dispute = OrderDispute::create([
            'order_id' => $order->id,
            'buyer_id' => $user->id,
            'seller_id' => $order->seller_id,
            'reason' => $data['reason'],
            'description' => $data['description'],
            'status' => OrderDispute::STATUS_OPEN,
        ]);

        return response()->json(['dispute' => $dispute->load('order')], 201);
    }

    public function show(Request $request, OrderDispute $dispute): JsonResponse
    {
        $this->authorizeParticipant($request, $dispute);

        return response()->json([
            'dispute' => $dispute->load('order', 'buyer', 'seller'),
        ]);
    }

    public function respond(Request $request, OrderDispute $dispute): JsonResponse
    {
        if ($dispute->seller_id !== $request->user()->id) {
            abort(403, 'Only the seller can respond to this dispute.');
        }
        if (! $dispute->isOpen()) {
            throw ValidationException::withMessages([
                'dispute' => 'This dispute is already resolved.',
            ]);
        }
        $data = $request->validate([
            'seller_response' => ['required', 'string', 'min:5', 'max:2000'],
        ]);
        $dispute->update([
            'seller_response' => $data['seller_response'],
            'seller_responded_at' => now(),
            'status' => OrderDispute::STATUS_SELLER_RESPONDED,
        ]);

        return response()->json(['dispute' => $dispute->load('order')]);
    }

    /** Admin resolution. Route is behind the admin middleware. */
    public function resolve(Request $request, OrderDispute $dispute): JsonResponse
    {
        if (! $dispute->isOpen()) {
            throw ValidationException::withMessages([
                'dispute' => 'This dispute is already resolved.',
            ]);
        }
        $data = $request->validate([
            'outcome' => ['required', Rule::in([
                OrderDispute::STATUS_RESOLVED_REFUND,
                OrderDispute::STATUS_RESOLVED_EXCHANGE,
                OrderDispute::STATUS_RESOLVED_REJECT,
            ])],
            'resolution_note' => ['required', 'string', 'min:5', 'max:2000'],
        ]);
        $dispute->update([
            'status' => $data['outcome'],
            'resolution_note' => $data['resolution_note'],
            'resolved_by' => $request->user()->id,
            'resolved_at' => now(),
        ]);

        return response()->json(['dispute' => $dispute->load('order')]);
    }

    private function authorizeParticipant(
        Request $request,
        OrderDispute $dispute
    ): void {
        $user = $request->user();
        if ($user->isAdmin()
            || $dispute->buyer_id === $user->id
            || $dispute->seller_id === $user->id) {
            return;
        }
        abort(403, 'You are not part of this dispute.');
    }
}
