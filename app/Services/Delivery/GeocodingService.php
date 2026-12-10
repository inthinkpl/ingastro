<?php

namespace App\Services\Delivery;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeocodingService
{
    /**
     * Zamienia adres tekstowy na współrzędne GPS (Lat, Lng) przy użyciu OpenStreetMap (Nominatim).
     */
    public function geocodeAddress(string $address): ?array
    {
        $clean = trim($address);
        if ($clean === '') {
            return null;
        }

        $cacheKey = 'geo_addr_' . md5(mb_strtolower($clean));

        return Cache::remember($cacheKey, now()->addDays(30), function () use ($clean) {
            try {
                $response = Http::withHeaders([
                    'User-Agent' => 'InGastroERP/1.0 (kontakt@ingastro.pl)',
                ])->timeout(5)->get('https://nominatim.openstreetmap.org/search', [
                    'q'            => $clean,
                    'countrycodes' => 'pl',
                    'format'       => 'json',
                    'limit'        => 1,
                ]);

                if ($response->successful() && !empty($response->json()[0])) {
                    $data = $response->json()[0];
                    return [
                        'lat' => (float) $data['lat'],
                        'lng' => (float) $data['lon'],
                    ];
                }
            } catch (\Throwable $e) {
                Log::error('Błąd geokodowania adresu: ' . $e->getMessage());
            }

            return null;
        });
    }
}