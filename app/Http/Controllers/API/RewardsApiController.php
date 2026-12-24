<?php

namespace App\Http\Controllers\API;

use App\Helpers\CommonHelper;
use App\Http\Controllers\Controller;
use App\Models\RewardSpin;
use App\Models\ScratchCard;
use App\Models\ScratchCardReward;
use App\Models\SpinWheelCampaign;
use App\Models\SpinWheelSegment;
use App\Services\RewardService;
use App\Services\SpinWheelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Settings > Rewards (admin): spin-the-wheel campaigns (per module, with the UI builder), scratch cards, and what was given. */
class RewardsApiController extends Controller
{
    /** The module the panel is on (header module switch): every setting, card and stat here is that module's. */
    private function moduleId(): int
    {
        return (int) ScratchCardReward::getCurrentModuleId() ?: 1;
    }

    /** Scratch cards earned in the current module. */
    private function cardsQuery()
    {
        return ScratchCard::where('module_id', $this->moduleId());
    }

    public function index()
    {
        $since = now()->subDays(30);
        return CommonHelper::responseWithData([
            'scratch_cards' => RewardService::settings('scratch_cards', $this->moduleId()),
            'card_rewards' => ScratchCardReward::orderBy('id')->get(),
            'stats' => [
                'spins_used' => $this->spins()->where('used_at', '>=', $since)->count(),
                'spins_wallet' => (float) $this->spins()->where('reward_type', 'wallet')->where('used_at', '>=', $since)->sum('reward_value'),
                'spins_promo' => $this->spins()->where('reward_type', 'promo_code')->where('used_at', '>=', $since)->count(),
                'cards_issued' => $this->cardsQuery()->where('created_at', '>=', $since)->count(),
                'cards_scratched' => $this->cardsQuery()->where('status', 'scratched')->where('scratched_at', '>=', $since)->count(),
                'cards_wallet' => (float) $this->cardsQuery()->where('status', 'scratched')->where('reward_type', 'wallet')->where('scratched_at', '>=', $since)->sum('reward_value'),
            ],
        ]);
    }

    /** Used spins of the module's campaigns. */
    private function spins()
    {
        return RewardSpin::where('status', 'used')->whereIn('campaign_id', SpinWheelCampaign::select('id'));
    }

    public function saveSettings(Request $request)
    {
        $key = $request->input('key');
        if ($key !== 'scratch_cards') {
            return CommonHelper::responseError('invalid_value');
        }
        $s = RewardService::saveSettings($key, (array) $request->input('settings', []), $this->moduleId());
        if ($key === 'scratch_cards' && $s['enabled'] && !ScratchCardReward::where('status', 1)->exists()) {
            return CommonHelper::responseSuccessWithData('scratch_cards_need_rewards', $s);
        }
        return CommonHelper::responseSuccessWithData('settings_updated_successfully', $s);
    }

    private function rules(bool $card): array
    {
        return [
            'title' => 'required|string|max:60',
            'reward_type' => 'required|in:wallet,promo_code,none',
            'value_type' => 'required|in:amount,percentage',
            'value' => 'required_unless:reward_type,none|nullable|numeric|min:0|max:100000000',
            'max_amount' => 'nullable|numeric|min:0|max:100000000',
            'min_order_amount' => 'nullable|numeric|min:0|max:100000000',
            'validity_days' => 'nullable|integer|min:1|max:365',
            'weight' => 'required|integer|min:0|max:100000',
            'status' => 'nullable|boolean',
            'trigger' => 'required|in:recharge,order,both',
        ];
    }

    private function fill($row, Request $request, bool $card)
    {
        $data = $request->only(array_keys($this->rules($card)));
        if (($data['value_type'] ?? '') === 'percentage' && (float) ($data['value'] ?? 0) > 100) {
            return 'percentage_max_100';
        }
        if (($data['reward_type'] ?? '') === 'none') {
            $data['value'] = 0;
        }
        foreach (['value', 'max_amount', 'min_order_amount'] as $k) {
            $data[$k] = round((float) ($data[$k] ?? 0), 2);
        }
        $data['validity_days'] = (int) ($data['validity_days'] ?? 7) ?: 7;
        $data['status'] = filter_var($request->input('status', true), FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $data['title'] = trim(strip_tags((string) $data['title']));
        $row->fill($data)->save();
        return null;
    }

    private function saveRow(Request $request, string $class, bool $card)
    {
        $v = Validator::make($request->all(), $this->rules($card));
        if ($v->fails()) {
            return CommonHelper::responseError($v->errors()->first());
        }
        $row = $request->filled('id') ? $class::find((int) $request->input('id')) : new $class();
        if (!$row) {
            return CommonHelper::responseError('data_not_found');
        }
        if ($err = $this->fill($row, $request, $card)) {
            return CommonHelper::responseError($err);
        }
        return CommonHelper::responseSuccessWithData('saved_successfully', $row->fresh());
    }

    public function saveCardReward(Request $request) { return $this->saveRow($request, ScratchCardReward::class, true); }

    public function deleteCardReward(Request $request)
    {
        ScratchCardReward::where('id', (int) $request->input('id'))->delete();
        return CommonHelper::responseSuccess('deleted_successfully');
    }

    /** Spins and cards given, newest first (with the customer). */
    /**
     * What a spin led to, for the Activity page: no_prize (Try again), credited (wallet money), and for a promo or cashback
     * code its real state: used (an order used it), expired (end date passed, unused) or unused.
     */
    private const SPIN_STATUS_SQL = "CASE WHEN r.reward_type = 'none' THEN 'no_prize' WHEN r.reward_type = 'wallet' THEN 'credited' "
        . "WHEN EXISTS (SELECT 1 FROM orders o WHERE o.promo_code_id = r.promo_code_id) THEN 'used' "
        . "WHEN p.end_date < CURDATE() THEN 'expired' ELSE 'unused' END";

    public function activity(Request $request)
    {
        $type = $request->input('type') === 'cards' ? 'cards' : 'spins';
        $limit = max(1, min(100, (int) $request->input('limit', 20)));
        $offset = max(0, (int) $request->input('offset', 0));
        $q = $type === 'spins'
            ? DB::table('reward_spins as r')->join('spin_wheel_campaigns as c', 'c.id', '=', 'r.campaign_id')
                ->leftJoin('promo_codes as p', 'p.id', '=', 'r.promo_code_id')
                ->where('c.module_id', (int) SpinWheelCampaign::getCurrentModuleId())->where('r.status', 'used')
                ->select('r.id', 'r.source', 'r.order_id', DB::raw(self::SPIN_STATUS_SQL . ' as status'), 'r.label as title', 'r.reward_type', 'r.reward_value', 'r.used_at as done_at', 'r.created_at', 'r.expires_at', 'c.name as campaign')
            : DB::table('scratch_cards as r')->where('r.module_id', $this->moduleId())->select('r.id', 'r.source', 'r.order_id', 'r.source_amount', 'r.status', 'r.title', 'r.reward_type', 'r.reward_value', 'r.scratched_at as done_at', 'r.created_at', 'r.expires_at');
        $q->leftJoin('users as u', 'u.id', '=', 'r.user_id')->addSelect('u.name as customer', 'r.user_id');
        if ($s = $request->input('status')) {
            $type === 'spins' ? $q->whereRaw(self::SPIN_STATUS_SQL . ' = ?', [$s]) : $q->where('r.status', $s);
        }
        if ($search = trim((string) $request->input('search'))) {
            $q->where(fn ($w) => $w->where('u.name', 'like', '%' . addcslashes($search, '%_\\') . '%')->orWhere('r.order_id', (int) $search));
        }
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('r.id')->offset($offset)->limit($limit)->get()
            ->map(fn ($r) => (array) $r + ['source_label' => $type === 'spins' ? ($r->campaign ?? 'Wheel') : ucfirst($r->source)]);
        return CommonHelper::responseWithData(['total' => $total, 'rows' => $rows]);
    }

    // ---------------------------------------------------------------- spin the wheel campaigns (current module)

    /** Builder defaults: theme, presets, placement. */
    private function meta(): array
    {
        $moduleId = (int) SpinWheelCampaign::getCurrentModuleId();
        return ['theme_defaults' => SpinWheelService::THEME_DEFAULTS, 'presets' => SpinWheelService::PRESETS,
            'design_defaults' => SpinWheelService::DESIGN_DEFAULTS, 'rim_styles' => SpinWheelService::RIM_STYLES, 'color_parts' => SpinWheelService::COLOR_PARTS, 'effects' => SpinWheelService::EFFECTS,
            'module_palette' => SpinWheelService::palette(SpinWheelService::DESIGN_DEFAULTS, $moduleId),
            'placement_defaults' => SpinWheelService::PLACEMENT_DEFAULTS, 'min_segments' => SpinWheelService::MIN_SEGMENTS,
            'max_segments' => SpinWheelService::MAX_SEGMENTS];
    }

    public function campaigns()
    {
        $rows = SpinWheelCampaign::orderByDesc('is_active')->orderByDesc('id')->get();
        $stats = RewardSpin::where('status', 'used')->whereIn('campaign_id', $rows->pluck('id'))
            ->selectRaw("campaign_id, COUNT(*) spins, SUM(CASE WHEN reward_type='wallet' THEN reward_value ELSE 0 END) wallet, SUM(reward_type<>'none') wins")
            ->groupBy('campaign_id')->get()->keyBy('campaign_id');
        $segs = SpinWheelSegment::withoutGlobalScope('module')->whereIn('campaign_id', $rows->pluck('id'))->where('status', 1)
            ->selectRaw('campaign_id, COUNT(*) n')->groupBy('campaign_id')->pluck('n', 'campaign_id');
        return CommonHelper::responseWithData([
            'campaigns' => $rows->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'title' => $c->title, 'state' => SpinWheelService::state($c), 'is_active' => (int) $c->is_active,
                'start_at' => $c->start_at?->format('Y-m-d H:i:s'), 'end_at' => $c->end_at?->format('Y-m-d H:i:s'),
                'segments' => (int) ($segs[$c->id] ?? 0), 'spins' => (int) ($stats[$c->id]->spins ?? 0), 'wins' => (int) ($stats[$c->id]->wins ?? 0),
                'wallet' => (float) ($stats[$c->id]->wallet ?? 0), 'theme' => SpinWheelService::theme($c->theme, (int) $c->module_id),
                'design' => SpinWheelService::design($c->theme),
                'wheel' => $this->wheelSegments($c),
            ])->values(),
        ] + $this->meta());
    }

    /** Active segments (label, colour) for the list thumbnails, coloured like the apps draw them. */
    private function wheelSegments(SpinWheelCampaign $c): array
    {
        $rows = SpinWheelSegment::withoutGlobalScope('module')->where('campaign_id', $c->id)->where('status', 1)->orderBy('sort')->orderBy('id')->get(['id', 'label', 'color']);
        $colors = SpinWheelService::segmentColors($c);
        return $rows->values()->map(fn ($s) => ['label' => $s->label, 'color' => $colors[$s->id] ?? $s->color])->all();
    }

    public function campaign(Request $request)
    {
        $id = (int) $request->input('id');
        if (!$id) {
            return CommonHelper::responseWithData(['campaign' => null, 'segments' => []] + $this->meta());
        }
        $c = SpinWheelCampaign::find($id);
        if (!$c) {
            return CommonHelper::responseError('data_not_found');
        }
        $wins = RewardSpin::where('campaign_id', $c->id)->where('status', 'used')->selectRaw('segment_id, COUNT(*) n')->groupBy('segment_id')->pluck('n', 'segment_id');
        $data = $c->toArray();
        $data['start_at'] = $c->start_at?->format('Y-m-d\TH:i');
        $data['end_at'] = $c->end_at?->format('Y-m-d\TH:i');
        $data['theme'] = SpinWheelService::theme($c->theme, (int) $c->module_id);
        $data['design'] = SpinWheelService::design($c->theme);
        $data['placement'] = SpinWheelService::placement($c->placement);
        return CommonHelper::responseWithData(['campaign' => $data,
            'segments' => $c->segments()->get()->map(fn ($s) => $s->toArray() + ['won' => (int) ($wins[$s->id] ?? 0)])] + $this->meta());
    }

    public function saveCampaign(Request $request)
    {
        $v = Validator::make($request->all(), [
            'id' => 'nullable|integer',
            'name' => 'required|string|max:100',
            'title' => 'required|string|max:100',
            'subtitle' => 'nullable|string|max:200',
            'button_text' => 'nullable|string|max:30',
            'terms' => 'nullable|string|max:3000',
            'start_at' => 'nullable|date',
            'end_at' => 'nullable|date',
            'spins_per_day' => 'required|integer|min:0|max:100',
            'max_spins_per_user' => 'nullable|integer|min:0|max:100000',
            'min_delivered_orders' => 'nullable|integer|min:0|max:1000',
            'daily_budget' => 'nullable|numeric|min:0|max:100000000',
            'code_prefix' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9]*$/'],
            'theme' => 'nullable|array',
            'design' => 'nullable|array',
            'placement' => 'nullable|array',
            'segments' => 'required|array|min:' . SpinWheelService::MIN_SEGMENTS . '|max:' . SpinWheelService::MAX_SEGMENTS,
            'segments.*.id' => 'nullable|integer',
            'segments.*.label' => 'required|string|max:60',
            'segments.*.reward_type' => 'required|in:wallet,promo_code,cashback,none',
            'segments.*.value_type' => 'nullable|in:amount,percentage',
            'segments.*.value' => 'nullable|numeric|min:0|max:100000000',
            'segments.*.max_amount' => 'nullable|numeric|min:0|max:100000000',
            'segments.*.min_order_amount' => 'nullable|numeric|min:0|max:100000000',
            'segments.*.validity_days' => 'nullable|integer|min:1|max:365',
            'segments.*.weight' => 'required|integer|min:0|max:100000',
            'segments.*.winner_limit' => 'nullable|integer|min:0|max:10000000',
            'segments.*.color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'segments.*.status' => 'nullable|boolean',
        ], ['segments.min' => 'spin_wheel_min_two_segments', 'segments.max' => 'spin_wheel_max_segments']);
        if ($v->fails()) {
            return CommonHelper::responseError($v->errors()->first());
        }
        if ($request->filled('start_at') && $request->filled('end_at') && strtotime($request->input('end_at')) <= strtotime($request->input('start_at'))) {
            return CommonHelper::responseError('end_date_must_be_after_start_date');
        }
        $segments = collect($request->input('segments'));
        foreach ($segments as $g) {
            $type = $g['reward_type'];
            if ($type !== 'none' && (float) ($g['value'] ?? 0) <= 0) {
                return CommonHelper::responseError('spin_wheel_prize_value_required');
            }
            if (in_array($type, ['promo_code', 'cashback'], true) && ($g['value_type'] ?? 'amount') === 'percentage' && (float) $g['value'] > 100) {
                return CommonHelper::responseError('percentage_max_100');
            }
        }
        $active = $segments->filter(fn ($g) => filter_var($g['status'] ?? true, FILTER_VALIDATE_BOOLEAN));
        if ($active->count() < SpinWheelService::MIN_SEGMENTS) {
            return CommonHelper::responseError('spin_wheel_min_two_segments');
        }
        if ((int) $active->sum(fn ($g) => (int) $g['weight']) <= 0) {
            return CommonHelper::responseError('spin_wheel_weights_required');
        }
        $c = $request->filled('id') ? SpinWheelCampaign::find((int) $request->input('id')) : new SpinWheelCampaign();
        if (!$c) {
            return CommonHelper::responseError('data_not_found');
        }
        $clean = fn ($k, $d = '') => trim(strip_tags((string) ($request->input($k) ?? $d)));
        DB::transaction(function () use ($c, $request, $segments, $clean) {
            $c->fill([
                'name' => $clean('name'), 'title' => $clean('title'), 'subtitle' => $clean('subtitle') ?: null,
                'button_text' => $clean('button_text') ?: 'SPIN', 'terms' => $clean('terms') ?: null,
                'start_at' => $request->input('start_at') ?: null, 'end_at' => $request->input('end_at') ?: null,
                'spins_per_day' => (int) $request->input('spins_per_day', 1), 'max_spins_per_user' => (int) $request->input('max_spins_per_user', 0),
                'min_delivered_orders' => (int) $request->input('min_delivered_orders', 0), 'daily_budget' => round((float) $request->input('daily_budget', 0), 2),
                'code_prefix' => strtoupper($clean('code_prefix', 'SPIN')) ?: 'SPIN',
                'theme' => SpinWheelService::theme($request->input('theme')) + SpinWheelService::design($request->input('design')), 'placement' => SpinWheelService::placement($request->input('placement')),
            ])->save();
            $keep = [];
            foreach ($segments->values() as $i => $g) {
                $row = !empty($g['id']) ? SpinWheelSegment::withoutGlobalScope('module')->where('campaign_id', $c->id)->find((int) $g['id']) : null;
                $row ??= new SpinWheelSegment(['campaign_id' => $c->id, 'module_id' => $c->module_id]);
                $type = $g['reward_type'];
                $row->fill([
                    'label' => trim(strip_tags((string) $g['label'])), 'reward_type' => $type,
                    'value_type' => in_array($type, ['promo_code', 'cashback'], true) && ($g['value_type'] ?? '') === 'percentage' ? 'percentage' : 'amount',
                    'value' => $type === 'none' ? 0 : round((float) ($g['value'] ?? 0), 2),
                    'max_amount' => round((float) ($g['max_amount'] ?? 0), 2), 'min_order_amount' => round((float) ($g['min_order_amount'] ?? 0), 2),
                    'validity_days' => (int) ($g['validity_days'] ?? 7) ?: 7, 'weight' => (int) $g['weight'],
                    'winner_limit' => (int) ($g['winner_limit'] ?? 0), 'color' => strtolower($g['color'] ?? '#3b82f6'),
                    'status' => filter_var($g['status'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 1 : 0, 'sort' => $i,
                ])->save();
                $keep[] = $row->id;
            }
            SpinWheelSegment::withoutGlobalScope('module')->where('campaign_id', $c->id)->whereNotIn('id', $keep)->delete();
        });
        return CommonHelper::responseSuccessWithData('spin_wheel_campaign_saved_successfully', ['id' => $c->id, 'state' => SpinWheelService::state($c->fresh())]);
    }

    /** Switch a campaign on (the module's other campaigns go off: one live wheel per module) or off. */
    public function toggleCampaign(Request $request)
    {
        $c = SpinWheelCampaign::find((int) $request->input('id'));
        if (!$c) {
            return CommonHelper::responseError('data_not_found');
        }
        $on = filter_var($request->input('active'), FILTER_VALIDATE_BOOLEAN);
        if ($on && $c->end_at && $c->end_at->isPast()) {
            return CommonHelper::responseError(str_replace(':date', $c->end_at->format('d M Y'), __('spin_wheel_campaign_ended')));
        }
        if ($on && SpinWheelService::activeSegments($c)->count() < SpinWheelService::MIN_SEGMENTS) {
            return CommonHelper::responseError('spin_wheel_min_two_segments');
        }
        DB::transaction(function () use ($c, $on) {
            if ($on) {
                SpinWheelCampaign::where('id', '!=', $c->id)->update(['is_active' => 0]);
            }
            $c->forceFill(['is_active' => $on ? 1 : 0])->save();
        });
        return CommonHelper::responseSuccessWithData($on ? 'spin_wheel_campaign_activated' : 'spin_wheel_campaign_deactivated', ['state' => SpinWheelService::state($c)]);
    }

    public function cloneCampaign(Request $request)
    {
        $c = SpinWheelCampaign::find((int) $request->input('id'));
        if (!$c) {
            return CommonHelper::responseError('data_not_found');
        }
        $copy = DB::transaction(function () use ($c) {
            $copy = $c->replicate()->fill(['name' => mb_substr($c->name . ' (copy)', 0, 100), 'is_active' => 0]);
            $copy->save();
            foreach ($c->segments()->get() as $g) {
                $g->replicate()->fill(['campaign_id' => $copy->id])->save();
            }
            return $copy;
        });
        return CommonHelper::responseSuccessWithData('spin_wheel_campaign_cloned', ['id' => $copy->id]);
    }

    /** Delete a campaign and its segments; the spins already played stay in the activity. */
    public function deleteCampaign(Request $request)
    {
        $c = SpinWheelCampaign::find((int) $request->input('id'));
        if (!$c) {
            return CommonHelper::responseError('data_not_found');
        }
        DB::transaction(function () use ($c) {
            SpinWheelSegment::withoutGlobalScope('module')->where('campaign_id', $c->id)->delete();
            $c->delete();
        });
        return CommonHelper::responseSuccess('deleted_successfully');
    }
}
