<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\BusinessRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class BusinessRuleController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', BusinessRule::class);

        $rules = BusinessRule::query()
            ->with('updater')
            ->orderBy('id')
            ->get();

        return view('master.business-rules.index', [
            'rules' => $rules,
        ]);
    }

    public function update(Request $request, BusinessRule $businessRule): RedirectResponse
    {
        Gate::authorize('update', $businessRule);

        $validated = $request->validate([
            'rule_value' => ['required', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $currentValue = is_array($businessRule->value) ? $businessRule->value : [];
        $valueKey = match ($businessRule->key) {
            'plafon_po_idr' => 'amount',
            'min_promo_margin_pct' => 'percentage',
            'max_auto_party_size' => 'guests',
            'default_lead_time_days' => 'days',
            default => array_key_first($currentValue) ?? 'value',
        };

        $castedValue = $businessRule->value_type === 'decimal'
            ? round((float) $validated['rule_value'], 2)
            : (int) round((float) $validated['rule_value']);

        $businessRule->update([
            'value' => [$valueKey => $castedValue],
            'description' => $validated['description'] ?? $businessRule->description,
            'updated_by' => $request->user()?->id,
        ]);

        return back()->with('success', "Aturan bisnis '{$businessRule->label}' berhasil diperbarui.");
    }
}
