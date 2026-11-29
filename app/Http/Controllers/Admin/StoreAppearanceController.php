<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class StoreAppearanceController extends Controller
{
    public function updateTheme(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'theme_mode' => ['required', 'string', 'in:dark,light'],
        ]);

        SystemSetting::set('theme_mode', $validated['theme_mode']);

        return redirect()->back()->with('success', 'Motyw sklepu został pomyślnie zaktualizowany.');
    }

    /**
     * Zapisuje treści strony (Mini-CMS), zdjęcia Hero/Logo, dane kontaktowe oraz Politykę Prywatności.
     */
    public function updateCms(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'restaurant_name'  => ['required', 'string', 'max:255'],
            'hero_badge'       => ['nullable', 'string', 'max:120'],
            'hero_title'       => ['nullable', 'string', 'max:255'],
            'hero_subtitle'    => ['nullable', 'string', 'max:500'],
            'about_title'      => ['nullable', 'string', 'max:255'],
            'about_text'       => ['nullable', 'string', 'max:3000'],
            'contact_title'    => ['nullable', 'string', 'max:255'],
            'contact_subtitle' => ['nullable', 'string', 'max:500'],
            'opening_hours'    => ['nullable', 'string', 'max:1000'],
            'restaurant_phone' => ['nullable', 'string', 'max:50'],
            'restaurant_email' => ['nullable', 'email', 'max:255'],
            'cms_map_embed_url'=> ['nullable', 'string', 'max:1000'],
            'privacy_policy'   => ['nullable', 'string', 'max:15000'],
            'logo'             => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
            'hero_image'       => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_logo'      => ['nullable', 'boolean'],
            'remove_hero_image'=> ['nullable', 'boolean'],
        ]);

        // Zapis pól tekstowych
        $textMap = [
            'restaurant_name'   => $validated['restaurant_name'],
            'cms_hero_badge'    => $validated['hero_badge'] ?? '',
            'cms_hero_title'    => $validated['hero_title'] ?? '',
            'cms_hero_subtitle' => $validated['hero_subtitle'] ?? '',
            'cms_about_title'   => $validated['about_title'] ?? '',
            'cms_about_text'    => $validated['about_text'] ?? '',
            'cms_contact_title' => $validated['contact_title'] ?? '',
            'cms_contact_subtitle' => $validated['contact_subtitle'] ?? '',
            'cms_opening_hours' => $validated['opening_hours'] ?? '',
            'restaurant_phone'  => $validated['restaurant_phone'] ?? '',
            'restaurant_email'  => $validated['restaurant_email'] ?? '',
            'cms_map_embed_url' => $this->extractIframeSrc($validated['cms_map_embed_url'] ?? ''),
            'cms_privacy_policy'=> $validated['privacy_policy'] ?? '',
        ];

        foreach ($textMap as $key => $value) {
            SystemSetting::set($key, $value);
        }

        // Usunięcie lub upload Logo (zapisuje automatycznie w storage/tenant_{id}/app/public/cms)
        if ($request->boolean('remove_logo')) {
            $oldLogo = SystemSetting::get('cms_logo_path');
            if ($oldLogo) {
                Storage::disk('public')->delete($oldLogo);
            }
            SystemSetting::set('cms_logo_path', '');
        } elseif ($request->hasFile('logo')) {
            $oldLogo = SystemSetting::get('cms_logo_path');
            if ($oldLogo) {
                Storage::disk('public')->delete($oldLogo);
            }
            $logoPath = $request->file('logo')->store('cms', 'public');
            SystemSetting::set('cms_logo_path', $logoPath);
        }

        // Usunięcie lub upload zdjęcia Hero
        if ($request->boolean('remove_hero_image')) {
            $oldHero = SystemSetting::get('cms_hero_image_path');
            if ($oldHero) {
                Storage::disk('public')->delete($oldHero);
            }
            SystemSetting::set('cms_hero_image_path', '');
        } elseif ($request->hasFile('hero_image')) {
            $oldHero = SystemSetting::get('cms_hero_image_path');
            if ($oldHero) {
                Storage::disk('public')->delete($oldHero);
            }
            $heroPath = $request->file('hero_image')->store('cms', 'public');
            SystemSetting::set('cms_hero_image_path', $heroPath);
        }

        return redirect()->back()->with('success', 'Treści i wygląd strony lokalu zostały zapisane.');
    }

    /**
     * Jeśli użytkownik wklei cały kod <iframe src="..."> z Google Maps, wyciąga sam URL src.
     */
    private function extractIframeSrc(string $input): string
    {
        $trimmed = trim($input);
        if (str_contains($trimmed, '<iframe') && preg_match('/src=["\']([^"\']+)["\']/', $trimmed, $matches)) {
            return $matches[1];
        }
        return $trimmed;
    }
}