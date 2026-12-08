<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\CouponController as ApiCouponController;
use App\Http\Controllers\Controller;
use App\Models\Coupon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminCouponController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Coupons', [
            'coupons' => Coupon::orderBy('id')->get(),
            'flash' => session('success'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(ApiCouponController::storeRules());
        $data['is_active'] = $data['is_active'] ?? true;
        Coupon::create($data);

        return back()->with('success', 'Coupon created.');
    }

    public function update(Request $request, Coupon $coupon): RedirectResponse
    {
        $data = $request->validate(ApiCouponController::updateRules());
        $coupon->update($data);

        return back()->with('success', 'Coupon updated.');
    }

    public function destroy(Coupon $coupon): RedirectResponse
    {
        $coupon->delete();

        return back()->with('success', 'Coupon deleted.');
    }
}
