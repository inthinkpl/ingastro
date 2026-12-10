<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <meta name="theme-color" content="#020617">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">

        @php
            $isTenant = function_exists('tenancy') && tenancy()->initialized;
            $siteTitle = $isTenant
                ? (\App\Models\SystemSetting::get('restaurant_name') ?: tenant('name') ?: config('app.name', 'Ingastro'))
                : 'InGastro – System POS, Zamówienia Online i KDS dla Gastronomii';
            $siteDescription = $isTenant
                ? (\App\Models\SystemSetting::get('cms_hero_subtitle') ?: 'Zamów ulubione dania bezpośrednio online z dostawą lub odbiorem osobistym.')
                : 'Kompleksowy system dla gastronomii: własny sklep online bez prowizji, POS, ekran kuchni KDS, aplikacja kuriera i magazyn BOM.';

            $tenantLogo = $isTenant ? \App\Models\SystemSetting::get('logo_path') : null;
            $tenantHero = $isTenant ? \App\Models\SystemSetting::get('hero_image_path') : null;

            $resolveAssetUrl = function (?string $path) {
                if (!$path) {
                    return null;
                }
                if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/')) {
                    return url($path);
                }
                return route('tenant.asset', ['path' => $path]);
            };

            $faviconUrl = $resolveAssetUrl($tenantLogo) ?: asset('favicon.svg');
            $ogImageUrl = $resolveAssetUrl($tenantHero ?: $tenantLogo) ?: asset('favicon.svg');
        @endphp

        <title inertia>{{ $siteTitle }}</title>
        <meta name="description" content="{{ $siteDescription }}">

        <script>
            window.customAppName = @json($siteTitle);
        </script>

        <!-- Dynamiczny Favicon -->
        <link head-key="favicon" rel="icon" href="{{ $faviconUrl }}">
        <link rel="apple-touch-icon" href="{{ $faviconUrl }}">

        <!-- Open Graph / Messenger / WhatsApp / Facebook -->
        <meta property="og:type" content="website">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:title" content="{{ $siteTitle }}">
        <meta property="og:description" content="{{ $siteDescription }}">
        <meta property="og:image" content="{{ $ogImageUrl }}">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $siteTitle }}">
        <meta name="twitter:description" content="{{ $siteDescription }}">
        <meta name="twitter:image" content="{{ $ogImageUrl }}">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>