<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\LoyaltySetting;
use App\Services\LoyaltyService;
use Exception;
use Illuminate\Http\Request;

class LoyaltyShopController extends Controller
{
    public function __construct(protected LoyaltyService $loyaltyService) {}

    /**
     * Sprawdza, czy numer telefonu posiada punkty zakwalifikowane do rabatu.
     */
    public function checkPoints(Request $request)
    {
        $validated = $request->validate([
            'phone' => 'required|string|min:9|max:20',
        ]);

        $phone    = $this->loyaltyService->normalizePhone($validated['phone']);
        $customer = Customer::where('phone', $phone)->first();
        $settings = LoyaltySetting::first();

        if (!$settings || !$settings->enabled || !$customer) {
            return response()->json(['eligible' => false]);
        }

        $isEligible       = (float) $customer->points_balance >= (float) $settings->min_points_to_redeem;
        $potentialDiscount = round((float) $customer->points_balance * (float) $settings->point_value, 2);

        return response()->json([
            'eligible'           => $isEligible,
            'points_balance'     => (float) $customer->points_balance,
            'min_required'       => (float) $settings->min_points_to_redeem,
            'potential_discount' => $potentialDiscount,
        ]);
    }

    /**
     * Wysyła kod weryfikacyjny SMS.
     */
    public function sendOtp(Request $request)
    {
        $validated = $request->validate([
            'phone' => 'required|string|min:9|max:20',
        ]);

        try {
            $this->loyaltyService->sendVerificationCode($validated['phone']);
            return response()->json(['success' => true, 'message' => 'Kod SMS został wysłany!']);
        } catch (Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Weryfikuje wpisany kod SMS i zwraca wartość rabatu.
     */
    public function verifyOtp(Request $request)
    {
        $validated = $request->validate([
            'phone' => 'required|string|min:9|max:20',
            'code'  => 'required|string|size:4',
        ]);

        try {
            $discountAmount = $this->loyaltyService->verifyAndCalculateDiscount($validated['phone'], $validated['code']);
            return response()->json([
                'success'         => true,
                'discount_amount' => $discountAmount,
                'message'         => "Kod poprawny! Przyznano rabat {$discountAmount} zł.",
            ]);
        } catch (Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }
}