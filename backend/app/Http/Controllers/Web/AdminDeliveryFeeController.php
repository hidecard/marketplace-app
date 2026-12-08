<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\DeliveryFeeController as ApiDeliveryFeeController;
use App\Http\Controllers\Controller;
use App\Models\DeliveryFee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminDeliveryFeeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/DeliveryFees', [
            'deliveryFees' => DeliveryFee::orderBy('id')->get(),
            'flash' => session('success'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->normalizeRegions($request);
        $data = $request->validate(ApiDeliveryFeeController::storeRules());
        $data['is_active'] = $data['is_active'] ?? true;
        if ($data['is_active']) {
            DeliveryFee::where('is_active', true)->update(['is_active' => false]);
        }
        DeliveryFee::create($data);

        return back()->with('success', 'Delivery fee created.');
    }

    public function update(Request $request, DeliveryFee $deliveryFee): RedirectResponse
    {
        $this->normalizeRegions($request);
        $data = $request->validate(ApiDeliveryFeeController::updateRules());
        if ($data['is_active'] ?? false) {
            DeliveryFee::where('is_active', true)->where('id', '!=', $deliveryFee->id)->update(['is_active' => false]);
        }
        $deliveryFee->update($data);

        return back()->with('success', 'Delivery fee updated.');
    }

    public function destroy(DeliveryFee $deliveryFee): RedirectResponse
    {
        $deliveryFee->delete();

        return back()->with('success', 'Delivery fee deleted.');
    }

    /**
     * The web form sends regions as a comma-separated string; the API
     * validation expects an array, so normalize before validating.
     */
    private function normalizeRegions(Request $request): void
    {
        if (is_string($request->input('regions'))) {
            $regions = collect(explode(',', $request->input('regions')))->map(fn ($value) => trim($value))->filter()->values()->all();
            $request->merge(['regions' => $regions]);
        }
    }
}
