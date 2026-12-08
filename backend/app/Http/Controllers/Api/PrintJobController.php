<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PosSale;
use App\Models\PrintJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PrintJobController extends Controller
{
    /**
     * Server-side POS print queue for the seller (admins see all shops).
     * The browser localStorage queue is only a fallback cache; this table
     * is the record of what still needs printing.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = PrintJob::query()->with(['posSale:id,total,payment_method,created_at'])->latest();
        if (! $user->isAdmin()) {
            $query->where('seller_id', $user->id);
            if ($user->shop) {
                $query->where('shop_id', $user->shop->id);
            }
        } elseif ($request->filled('shop_id')) {
            $query->where('shop_id', $request->integer('shop_id'));
        }
        if ($request->filled('status') && in_array($request->string('status')->toString(), PrintJob::STATUSES, true)) {
            $query->where('status', $request->string('status')->toString());
        }

        return response()->json($query->paginate(min($request->integer('per_page', 30), 100)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pos_sale_id' => ['required', 'integer', 'exists:pos_sales,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $sale = PosSale::query()->findOrFail($data['pos_sale_id']);
        $this->authorizeSale($request, $sale);

        $job = PrintJob::query()->firstOrCreate(
            ['pos_sale_id' => $sale->id, 'type' => 'pos_receipt'],
            [
                'shop_id' => $sale->shop_id,
                'seller_id' => $sale->seller_id,
                'status' => PrintJob::STATUS_PENDING,
                'payload' => $sale->only(['id', 'subtotal', 'discount', 'tax', 'total', 'payment_method', 'items', 'created_at']) + ['shop_name' => $sale->shop?->name ?? ''],
                'reason' => $data['reason'] ?? null,
            ]
        );
        $wasCreated = $job->wasRecentlyCreated;
        if (! $wasCreated && $job->status !== PrintJob::STATUS_PENDING) {
            $job->update(['status' => PrintJob::STATUS_PENDING, 'reason' => $data['reason'] ?? $job->reason]);
        } elseif (! $wasCreated && isset($data['reason'])) {
            $job->update(['reason' => $data['reason']]);
        }

        return response()->json(['print_job' => $job->fresh(), 'replayed' => ! $wasCreated], $wasCreated ? 201 : 200);
    }

    public function retry(Request $request, PrintJob $printJob): JsonResponse
    {
        $this->authorizeJob($request, $printJob);
        $printJob->update(['status' => PrintJob::STATUS_PENDING, 'attempts' => $printJob->attempts + 1]);

        return response()->json(['print_job' => $printJob->fresh()]);
    }

    public function markPrinted(Request $request, PrintJob $printJob): JsonResponse
    {
        $this->authorizeJob($request, $printJob);
        $printJob->update(['status' => PrintJob::STATUS_PRINTED, 'printed_at' => now()]);

        return response()->json(['print_job' => $printJob->fresh()]);
    }

    public function discard(Request $request, PrintJob $printJob): JsonResponse
    {
        $this->authorizeJob($request, $printJob);
        $printJob->update(['status' => PrintJob::STATUS_DISCARDED]);

        return response()->json(['print_job' => $printJob->fresh()]);
    }

    private function authorizeSale(Request $request, PosSale $sale): void
    {
        $user = $request->user();
        if (! $user->isAdmin() && (int) $sale->seller_id !== (int) $user->id) {
            abort(403, 'Only the sale seller or an admin can queue a print job for this sale.');
        }
    }

    private function authorizeJob(Request $request, PrintJob $printJob): void
    {
        $user = $request->user();
        if (! $user->isAdmin() && (int) $printJob->seller_id !== (int) $user->id) {
            abort(403, 'Only the job owner or an admin can update this print job.');
        }
    }
}
