<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Report;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class AbuseReportController extends Controller
{
    public const REPORTABLE_TYPES = ['product', 'shop', 'user', 'order'];

    public const REASONS = ['spam', 'fraud', 'counterfeit', 'harassment', 'inappropriate_content', 'other'];

    public const REVIEW_DECISIONS = ['resolved', 'dismissed'];

    public function create(Request $request, string $type, int $id): Response
    {
        abort_unless(in_array($type, self::REPORTABLE_TYPES, true), 404);
        $target = $this->resolveTarget($type, $id, $request->user());

        return Inertia::render('Reports/Create', [
            'target' => ['type' => $type, 'id' => $id, 'label' => $target['label'], 'meta' => $target['meta'], 'href' => $target['href']],
            'reasons' => self::REASONS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reportable_type' => ['required', 'string', 'in:'.implode(',', self::REPORTABLE_TYPES)],
            'reportable_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'in:'.implode(',', self::REASONS)],
            'details' => ['nullable', 'string', 'max:5000'],
            'idempotency_key' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/'],
        ]);

        if (($data['idempotency_key'] ?? null) && Cache::has($this->idempotencyCacheKey($request->user()->id, $data['idempotency_key']))) {
            return back()->with('success', 'Thank you. Your report has been submitted for review.');
        }

        $target = $this->resolveTarget($data['reportable_type'], $data['reportable_id'], $request->user());

        $report = Report::create([
            'reporter_id' => $request->user()->id,
            'product_id' => $target['columns']['product_id'] ?? null,
            'shop_id' => $target['columns']['shop_id'] ?? null,
            'reported_user_id' => $target['columns']['reported_user_id'] ?? null,
            'order_id' => $target['columns']['order_id'] ?? null,
            'reason' => $data['reason'],
            'description' => $data['details'] ?? null,
            'status' => 'pending',
        ]);
        if ($data['idempotency_key'] ?? null) {
            Cache::put($this->idempotencyCacheKey($request->user()->id, $data['idempotency_key']), $report->id, now()->addDay());
        }

        return back()->with('success', 'Thank you. Your report has been submitted for review.');
    }

    private function idempotencyCacheKey(int $userId, string $key): string
    {
        return 'web-report:'.$userId.':'.hash('sha256', $key);
    }

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'string', 'in:pending,resolved,dismissed'],
            'type' => ['sometimes', 'string', 'in:'.implode(',', self::REPORTABLE_TYPES)],
        ]);

        $reports = Report::query()
            ->with(['reporter:id,name', 'product:id,title', 'shop:id,name', 'reportedUser:id,name', 'order:id,order_number'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['type'] ?? null, function ($query, $type): void {
                // A report targets exactly one entity. Product, shop and
                // order reports also record the reported user, so a "user"
                // report is one with no product/shop/order attached.
                if ($type === 'product') {
                    $query->whereNotNull('product_id');
                }
                if ($type === 'shop') {
                    $query->whereNotNull('shop_id');
                }
                if ($type === 'order') {
                    $query->whereNotNull('order_id');
                }
                if ($type === 'user') {
                    $query->whereNotNull('reported_user_id')->whereNull('product_id')->whereNull('shop_id')->whereNull('order_id');
                }
            })
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Admin/Reports', [
            'cards' => [
                ['label' => 'Orders', 'value' => Order::count()],
                ['label' => 'GMV', 'value' => number_format((float) Order::whereNotIn('status', ['cancelled'])->sum('total')).' MMK'],
                ['label' => 'Active users', 'value' => User::where('status', 'active')->count()],
                ['label' => 'Verified shops', 'value' => Shop::where('verified', true)->count()],
            ],
            'counts' => [
                'pending' => Report::where('status', 'pending')->count(),
                'resolved' => Report::where('status', 'resolved')->count(),
                'dismissed' => Report::where('status', 'dismissed')->count(),
            ],
            'reports' => $reports,
            'filters' => ['status' => $filters['status'] ?? 'all', 'type' => $filters['type'] ?? 'all'],
        ]);
    }

    public function review(Request $request, Report $report): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'string', 'in:'.implode(',', self::REVIEW_DECISIONS)],
            'note' => ['nullable', 'string', 'max:5000'],
        ]);
        abort_if($report->status !== 'pending', 422, 'Only pending reports can be reviewed.');

        $report->update(['status' => $data['decision'], 'resolution_note' => $data['note'] ?? null, 'reviewed_by' => $request->user()->id]);

        return back()->with('success', "Report {$data['decision']}.");
    }

    /**
     * Resolve a reportable target, enforcing that it exists and that the
     * reporter is not reporting their own product/shop (or themself).
     * For orders the reporter must be the buyer or the seller; the reported
     * user is the other party to the order.
     *
     * @return array{label: string, meta: string, href: string|null, columns: array<string, int|null>}
     */
    protected function resolveTarget(string $type, int $id, User $reporter): array
    {
        if ($type === 'product') {
            $product = Product::findOrFail($id);
            abort_if((int) $product->seller_id === (int) $reporter->id, 422, 'You cannot report your own product.');

            return ['label' => $product->title ?: $product->name, 'meta' => 'Product · '.number_format((float) $product->price).' MMK', 'href' => '/products/'.$product->id, 'columns' => ['product_id' => $product->id, 'reported_user_id' => $product->seller_id]];
        }

        if ($type === 'shop') {
            $shop = Shop::findOrFail($id);
            abort_if((int) $shop->owner_id === (int) $reporter->id, 422, 'You cannot report your own shop.');

            return ['label' => $shop->name, 'meta' => 'Shop'.($shop->verified ? ' · Verified' : ''), 'href' => '/shops/'.$shop->id, 'columns' => ['shop_id' => $shop->id, 'reported_user_id' => $shop->owner_id]];
        }

        if ($type === 'user') {
            $user = User::findOrFail($id);
            abort_if((int) $user->id === (int) $reporter->id, 422, 'You cannot report yourself.');

            return ['label' => $user->name, 'meta' => 'User · '.$user->email, 'href' => null, 'columns' => ['reported_user_id' => $user->id]];
        }

        $order = Order::findOrFail($id);
        abort_unless((int) $order->buyer_id === (int) $reporter->id || (int) $order->seller_id === (int) $reporter->id, 403, 'You can only report an order you are part of.');
        $counterparty = (int) $order->buyer_id === (int) $reporter->id ? $order->seller_id : $order->buyer_id;

        return ['label' => '#'.$order->order_number, 'meta' => 'Order · '.ucfirst($order->status).' · '.number_format((float) $order->total).' MMK', 'href' => '/orders/'.$order->id, 'columns' => ['order_id' => $order->id, 'reported_user_id' => $counterparty]];
    }
}
