<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\ProductOptionGroup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductOptionGroupController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'                   => ['required', 'string', 'max:255'],
            'selection_type'         => ['required', 'in:single,multiple'],
            'is_required'            => ['required', 'boolean'],
            'min_selections'         => ['nullable', 'integer', 'min:0'],
            'max_selections'         => ['nullable', 'integer', 'min:1'],
            'sort_order'             => ['nullable', 'integer', 'min:0'],
            'options'                => ['required', 'array', 'min:1'],
            'options.*.name'           => ['required', 'string', 'max:255'],
            'options.*.price_modifier' => ['nullable', 'numeric', 'min:0'],
            'product_ids'            => ['nullable', 'array'],
            'product_ids.*'          => ['integer', 'exists:products,id'],
        ]);

        DB::transaction(function () use ($validated) {
            $isSingle = $validated['selection_type'] === 'single';
            $minSelections = $validated['is_required']
                ? max(1, (int) ($validated['min_selections'] ?? 1))
                : 0;
            $maxSelections = $isSingle
                ? 1
                : ($validated['max_selections'] ?? null);

            $group = ProductOptionGroup::create([
                'name'           => $validated['name'],
                'selection_type' => $validated['selection_type'],
                'is_required'    => $validated['is_required'],
                'min_selections' => $minSelections,
                'max_selections' => $maxSelections,
                'sort_order'     => $validated['sort_order'] ?? 0,
                'is_active'      => true,
            ]);

            foreach ($validated['options'] as $index => $opt) {
                $group->options()->create([
                    'name'           => $opt['name'],
                    'price_modifier' => (float) ($opt['price_modifier'] ?? 0),
                    'sort_order'     => $index,
                    'is_active'      => true,
                ]);
            }

            $group->products()->sync($validated['product_ids'] ?? []);
        });

        return redirect()->back()->with('success', 'Grupa opcji wyboru została utworzona i przypisana do wybranych produktów.');
    }

    public function update(Request $request, ProductOptionGroup $optionGroup)
    {
        $validated = $request->validate([
            'name'                   => ['required', 'string', 'max:255'],
            'selection_type'         => ['required', 'in:single,multiple'],
            'is_required'            => ['required', 'boolean'],
            'min_selections'         => ['nullable', 'integer', 'min:0'],
            'max_selections'         => ['nullable', 'integer', 'min:1'],
            'sort_order'             => ['nullable', 'integer', 'min:0'],
            'is_active'              => ['nullable', 'boolean'],
            'options'                => ['required', 'array', 'min:1'],
            'options.*.id'             => ['nullable', 'exists:product_options,id'],
            'options.*.name'           => ['required', 'string', 'max:255'],
            'options.*.price_modifier' => ['nullable', 'numeric', 'min:0'],
            'product_ids'            => ['nullable', 'array'],
            'product_ids.*'          => ['integer', 'exists:products,id'],
        ]);

        DB::transaction(function () use ($validated, $optionGroup) {
            $isSingle = $validated['selection_type'] === 'single';
            $minSelections = $validated['is_required']
                ? max(1, (int) ($validated['min_selections'] ?? 1))
                : 0;
            $maxSelections = $isSingle
                ? 1
                : ($validated['max_selections'] ?? null);

            $optionGroup->update([
                'name'           => $validated['name'],
                'selection_type' => $validated['selection_type'],
                'is_required'    => $validated['is_required'],
                'min_selections' => $minSelections,
                'max_selections' => $maxSelections,
                'sort_order'     => $validated['sort_order'] ?? $optionGroup->sort_order,
                'is_active'      => $validated['is_active'] ?? true,
            ]);

            $keptOptionIds = [];
            foreach ($validated['options'] as $index => $opt) {
                if (!empty($opt['id'])) {
                    $existing = $optionGroup->options()->find($opt['id']);
                    if ($existing) {
                        $existing->update([
                            'name'           => $opt['name'],
                            'price_modifier' => (float) ($opt['price_modifier'] ?? 0),
                            'sort_order'     => $index,
                            'is_active'      => true,
                        ]);
                        $keptOptionIds[] = $existing->id;
                    }
                } else {
                    $created = $optionGroup->options()->create([
                        'name'           => $opt['name'],
                        'price_modifier' => (float) ($opt['price_modifier'] ?? 0),
                        'sort_order'     => $index,
                        'is_active'      => true,
                    ]);
                    $keptOptionIds[] = $created->id;
                }
            }

            $optionGroup->options()->whereNotIn('id', $keptOptionIds)->update(['is_active' => false]);

            if (array_key_exists('product_ids', $validated)) {
                $optionGroup->products()->sync($validated['product_ids'] ?? []);
            }
        });

        return redirect()->back()->with('success', 'Grupa opcji wyboru oraz przypisane produkty zostały zaktualizowane.');
    }

    public function destroy(ProductOptionGroup $optionGroup)
    {
        $optionGroup->products()->detach();
        $optionGroup->delete();

        return redirect()->back()->with('success', 'Grupa opcji została usunięta.');
    }
}