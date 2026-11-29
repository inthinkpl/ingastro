<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Controllers\Central\CentralSubscriptionController;

class SubscriptionController extends Controller
{
    /**
     * Obsługa tradycyjnego przekierowania GET z adresu /subscription/checkout/{planId}
     */
    public function checkout(Request $request, $planId)
    {
        $request->merge(['plan_id' => $planId]);

        $response = app(CentralSubscriptionController::class)->checkoutStripe($request);

        if ($response instanceof \Illuminate\Http\JsonResponse) {
            $data = $response->getData(true);
            if (!empty($data['url'])) {
                return redirect()->away($data['url']);
            }
        }

        return back()->with('error', 'Nie udało się wygenerować sesji płatności Stripe.');
    }

    /**
     * 💳 Obsługa powrotu z udanej płatności Stripe (Success Callback)
     * Automatyczne wyjęcie konta z archiwum i przedłużenie dostępu.
     */
    public function success(Request $request)
    {
        $tenant = tenant();

        if ($tenant) {
            // Reaktywacja konta: czyszczenie daty archiwizacji i zmiana statusu
            $tenant->update([
                'archived_at' => null,
                'subscription_status' => 'active',
                'subscription_ends_at' => now()->addMonth()->format('Y-m-d H:i:s'),
            ]);
        }

        return redirect()->route('admin.settings.edit', ['tab' => 'subscription'])
            ->with('success', 'Płatność zaksięgowana! Twoje konto zostało pomyślnie przywrócone z archiwum.');
    }
}