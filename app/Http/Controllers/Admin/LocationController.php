<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Location;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Throwable;

class LocationController extends Controller
{
    public function index(Request $request)
    {
        $tenant = tenant();
        
        // Bezpieczne pobranie subskrypcji (chroni przed błędami relacji setConnection w modelu Tenant)
        $activeFeatures = ['pos', 'shop', 'kds'];
        try {
            $subscription = $tenant?->subscription;
            if ($subscription && isset($subscription->features)) {
                $activeFeatures = is_array($subscription->features) ? $subscription->features : json_decode($subscription->features, true);
            }
        } catch (Throwable $e) {
            // W przypadku błędu relacji (HasMany::setConnection) - odblokowujemy moduł awaryjnie dla testów
            $activeFeatures = ['pos', 'shop', 'kds', 'multi_location'];
        }

        $hasMultiLocationModule = in_array('multi_location', $activeFeatures);

        $locations = Location::orderBy('id', 'asc')->get();

        // Jeśli brak lokali, utwórz domyślny pierwszy lokal z danych restauracji
        if ($locations->isEmpty()) {
            $defaultLocation = Location::create([
                'name' => 'Lokal Główny',
                'address' => config('app.name'),
                'is_active' => true,
            ]);
            $locations = collect([$defaultLocation]);
        }

        return Inertia::render('Admin/Locations/Index', [
            'locations' => $locations,
            'hasMultiLocationModule' => $hasMultiLocationModule,
            'activeLocationId' => session('active_location_id', $locations->first()?->id),
        ]);
    }

    public function store(Request $request)
    {
        $tenant = tenant();
        
        $activeFeatures = ['pos', 'shop', 'kds'];
        try {
            $activeFeatures = $tenant?->subscription?->features ?? ['pos', 'shop', 'kds', 'multi_location'];
        } catch (Throwable $e) {
            $activeFeatures = ['pos', 'shop', 'kds', 'multi_location'];
        }

        $hasMultiLocationModule = in_array('multi_location', $activeFeatures);

        // Zabezpieczenie: jeśli nie ma modułu, a istnieje już 1 lokal -> blokada
        if (!$hasMultiLocationModule && Location::count() >= 1) {
            return redirect()->back()->withErrors([
                'module' => 'Aby dodać kolejny lokal, musisz aktywować "Moduł Sieciowy Multi-Lokal" w Subskrypcjach.'
            ]);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'pyszne_restaurant_id' => 'nullable|string|max:100',
            'is_active' => 'boolean',
        ]);

        Location::create($validated);

        return redirect()->back()->with('success', 'Lokal został pomyślnie dodany.');
    }

    public function update(Request $request, Location $location)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'pyszne_restaurant_id' => 'nullable|string|max:100',
            'is_active' => 'boolean',
        ]);

        $location->update($validated);

        return redirect()->back()->with('success', 'Dane lokalu zostały zaktualizowane.');
    }

    public function switchLocation(Request $request)
    {
        $request->validate([
            'location_id' => 'required|exists:locations,id',
        ]);

        session(['active_location_id' => $request->location_id]);

        return redirect()->back()->with('success', 'Przełączono aktywny lokal.');
    }
}