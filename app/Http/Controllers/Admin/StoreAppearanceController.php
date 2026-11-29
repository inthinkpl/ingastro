<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StoreAppearanceController extends Controller
{
    /**
     * Zapisuje preferencje motywu e-commerce w SystemSetting.
     */
    public function updateTheme(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'theme_mode' => ['required', 'string', 'in:dark,light'],
        ]);

        SystemSetting::set('theme_mode', $validated['theme_mode']);

        return redirect()->back()->with('success', 'Motyw sklepu został pomyślnie zaktualizowany.');
    }
}