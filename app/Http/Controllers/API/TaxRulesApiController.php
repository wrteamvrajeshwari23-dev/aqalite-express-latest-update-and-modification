<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\Tax;
use App\Models\TaxRule;
use App\Models\TaxRuleComponent;
use App\Services\TaxService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class TaxRulesApiController extends Controller
{
    public function list(Request $request)
    {
        $moduleId = $request->header('X-Module-Id') ?: 1;
        $query = TaxRule::with(['components', 'category:id,title,code', 'country:id,name,code'])
            ->select('tax_rules.*')
            // Products charging this rule's category: the delete dialog says "cannot delete" up front.
            ->addSelect(['products_count' => \DB::table('products')->selectRaw('count(*)')->whereColumn('products.tax_id', 'tax_rules.tax_id')])
            ->where('module_id', $moduleId)->orderBy('id', 'DESC');

        if ($request->filled('country_id')) {
            $query->where('country_id', $request->country_id);
        }
        if ($request->filled('tax_id')) {
            $query->where('tax_id', $request->tax_id);
        }
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', (int) $request->status);
        }
        if ($request->filled('search')) {
            $q = '%' . $request->search . '%';
            $query->where(fn ($w) => $w->where('state', 'like', $q)
                ->orWhereHas('category', fn ($c) => $c->where('title', 'like', $q))
                ->orWhereHas('country', fn ($c) => $c->where('name', 'like', $q)));
        }

        $total = $query->count();
        $limit = (int) $request->get('limit', 10);
        if ($limit > 0) {
            $query->skip((int) $request->get('offset', 0))->take($limit);
        }

        return CommonHelper::responseWithData($query->get(), $total);
    }

    /** Countries and states that already have rules (for the filter / state suggestions). */
    public function options()
    {
        return CommonHelper::responseWithData([
            'countries' => Country::where('status', 1)->orderBy('name')->get(['id', 'name', 'code']),
            'states'    => DB::table('user_addresses')->whereNotNull('state')->where('state', '!=', '')
                ->union(DB::table('sellers')->select('state')->whereNotNull('state')->where('state', '!=', ''))
                ->union(DB::table('tax_rules')->select('state')->whereNotNull('state')->where('state', '!=', ''))
                ->select('state')->distinct()->orderBy('state')->pluck('state'),
        ]);
    }

    /**
     * State / province names for a country, from database/data/country_states.json (no extra
     * packages). The country is found by its ISO code, else by its English name; an unknown
     * country returns an empty list and the panel falls back to a free-text field.
     */
    public function states(Request $request)
    {
        $country = Country::find($request->country_id);
        $file = database_path('data/country_states.json');
        if (!$country || !is_file($file)) {
            return CommonHelper::responseWithData([]);
        }
        $data = json_decode(file_get_contents($file), true) ?: [];
        $code = strtoupper(trim((string) $country->code));
        if (!isset($data['states'][$code])) {
            $code = $data['names'][mb_strtolower(trim((string) $country->name))] ?? '';
        }
        return CommonHelper::responseWithData($data['states'][$code] ?? []);
    }

    public function save(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id'                      => 'nullable|exists:tax_rules,id', // editing a rule deleted meanwhile
            'tax_id'                  => 'required|exists:taxes,id',
            'country_id'              => 'required|exists:countries,id',
            'state'                   => 'nullable|string|max:191',
            'place_of_supply'         => 'required|in:any,same,different',
            'status'                  => 'nullable|in:0,1',
            'components'              => 'required|array|min:1',
            'components.*.name'       => 'required|string|max:191',
            'components.*.percentage' => 'required|numeric|gt:0|max:100',
        ]);
        if ($validator->fails()) {
            return CommonHelper::responseError($validator->errors()->first());
        }
        $total = collect($request->components)->sum(fn ($c) => (float) $c['percentage']);
        if ($total <= 0) {
            return CommonHelper::responseError('total_rate_must_be_greater_than_0');
        }
        if ($total > 100) {
            return CommonHelper::responseError('total_rate_cannot_exceed_100');
        }

        $state = trim((string) $request->state) ?: null;

        // Same country + state + category + place of supply must be unique.
        $dup = TaxRule::where('tax_id', $request->tax_id)->where('country_id', $request->country_id)
            ->where('place_of_supply', $request->place_of_supply)
            ->when($state === null, fn ($q) => $q->where(fn ($w) => $w->whereNull('state')->orWhere('state', '')), fn ($q) => $q->where('state', $state))
            ->when($request->filled('id'), fn ($q) => $q->where('id', '!=', $request->id))
            ->exists();
        if ($dup) {
            return CommonHelper::responseError('a_rule_for_this_country_region_category_and_place_of_supply_already_exists');
        }

        DB::transaction(function () use ($request, $state, &$rule) {
            $rule = $request->filled('id') ? TaxRule::findOrFail($request->id) : new TaxRule();
            $oldTaxId = $rule->tax_id;
            $rule->fill([
                'module_id'       => $request->header('X-Module-Id') ?: 1,
                'tax_id'          => $request->tax_id,
                'country_id'      => $request->country_id,
                'state'           => $state,
                'place_of_supply' => $request->place_of_supply,
                'status'          => $request->has('status') ? (int) $request->status : 1,
            ])->save();

            TaxRuleComponent::where('tax_rule_id', $rule->id)->delete();
            foreach (array_values($request->components) as $i => $c) {
                TaxRuleComponent::create([
                    'tax_rule_id' => $rule->id, 'name' => $c['name'],
                    'percentage'  => $c['percentage'], 'position' => $i,
                ]);
            }
            TaxService::syncCategoryRate((int) $rule->tax_id);
            if ($oldTaxId && $oldTaxId != $rule->tax_id) {
                TaxService::syncCategoryRate((int) $oldTaxId);
            }
        });

        return CommonHelper::responseSuccessWithData('tax_rule_saved_successfully', $rule->load('components'));
    }

    public function delete(Request $request)
    {
        $rule = TaxRule::find($request->id);
        if (!$rule) {
            return CommonHelper::responseError('tax_rule_not_found');
        }
        // In use: products charge this rule's tax category, so removing the rate would change their tax.
        $productCount = \DB::table('products')->where('tax_id', $rule->tax_id)->count();
        if ($productCount > 0) {
            return CommonHelper::responseError(__('tax_rule_in_use_cannot_be_deleted', ['count' => $productCount]));
        }
        TaxRuleComponent::where('tax_rule_id', $rule->id)->delete();
        $taxId = (int) $rule->tax_id;
        $rule->delete();
        TaxService::syncCategoryRate($taxId);
        return CommonHelper::responseSuccess('tax_rule_deleted_successfully');
    }
}
