<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Services\SpinWheelService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Demo data for Settings > Rewards, in every module:
 *  - a spin-the-wheel campaign ("Daily Spin & Win", live, its own design preset) with 10 segments;
 *  - 10 scratch card rewards (recharge, order and both).
 *
 *   php artisan db:seed --class=RewardsDemoSeeder
 *
 * Safe to run again: the campaign is matched by module + name, segments by campaign + label, card rewards by module +
 * title, and updated, never duplicated. The demo campaign is switched on only when the module has no other live
 * campaign; scratch cards stay as they are (switch them on in Settings > Rewards).
 */
class RewardsDemoSeeder extends Seeder
{
    /** Per module: [promo word, minimum order for promo prizes, scale of the wallet amounts, design preset, code prefix]. */
    private const THEMES = [
        'grocery' => ['Grocery', 299, 1, 'fresh', 'GROC'],
        'pharmacy' => ['Medicine', 399, 1, 'midnight', 'MEDS'],
        'ecommerce' => ['Shopping', 999, 2, 'royal', 'SHOP'],
        'food' => ['Food', 199, 1, 'sunset', 'FOOD'],
    ];
    private const CAMPAIGN = 'Daily Spin & Win (demo)';

    private const COLORS = ['#ef4444', '#f59e0b', '#10b981', '#3b82f6', '#8b5cf6', '#ec4899', '#14b8a6', '#f97316', '#6366f1', '#84cc16'];

    public function run(): void
    {
        if (!Schema::hasTable('spin_wheel_campaigns') || !Schema::hasColumn('scratch_card_rewards', 'module_id')) {
            $this->command?->error('Run php artisan migrate first (4.0.5 step 12).');
            return;
        }
        $cur = (string) (Setting::get_value('currency') ?: '');
        foreach (DB::table('modules')->orderBy('id')->get(['id', 'name']) as $module) {
            [$word, $minOrder, $x, $preset, $prefix] = $this->theme((string) $module->name);
            $now = now();

            // Spin the wheel: one home-page campaign with its design (UI builder preset) and placement
            $theme = array_merge(SpinWheelService::THEME_DEFAULTS, SpinWheelService::PRESETS[$preset], ['preset' => $preset]);
            $live = DB::table('spin_wheel_campaigns')->where('module_id', $module->id)->where('is_active', 1)->where('name', '!=', self::CAMPAIGN)->exists();
            DB::table('spin_wheel_campaigns')->updateOrInsert(['module_id' => $module->id, 'name' => self::CAMPAIGN], [
                'title' => 'Spin & Win', 'subtitle' => 'Spin the wheel every day for ' . $word . ' cashback and discount codes',
                'button_text' => 'SPIN', 'terms' => "One spin a day for signed-in customers.\nWallet prizes are added at once; discount codes are valid for the days shown and are for your account only.",
                'start_at' => null, 'end_at' => null, 'is_active' => $live ? 0 : 1, 'spins_per_day' => 1, 'max_spins_per_user' => 0,
                'min_delivered_orders' => 0, 'daily_budget' => 2000 * $x, 'code_prefix' => $prefix,
                'theme' => json_encode($theme), 'placement' => json_encode(SpinWheelService::PLACEMENT_DEFAULTS),
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $campaignId = (int) DB::table('spin_wheel_campaigns')->where('module_id', $module->id)->where('name', self::CAMPAIGN)->value('id');

            // 10 segments (label = what the wheel shows, weight = chance, winner limit = total wins allowed)
            $segments = [
                [$cur . (10 * $x) . ' Cash', 'wallet', 'amount', 10 * $x, 0, 0, 7, 22, 0],
                [$cur . (25 * $x) . ' Cash', 'wallet', 'amount', 25 * $x, 0, 0, 7, 12, 0],
                [$cur . (50 * $x) . ' Cash', 'wallet', 'amount', 50 * $x, 0, 0, 7, 5, 200],
                [$cur . (100 * $x) . ' Cash', 'wallet', 'amount', 100 * $x, 0, 0, 7, 1, 20],
                ['5% Off', 'promo_code', 'percentage', 5, 50 * $x, $minOrder, 7, 14, 0],
                ['10% Off', 'promo_code', 'percentage', 10, 100 * $x, $minOrder, 7, 9, 0],
                [$cur . (40 * $x) . ' Cashback', 'cashback', 'amount', 40 * $x, 0, $minOrder, 10, 4, 0],
                [$cur . (75 * $x) . ' Off', 'promo_code', 'amount', 75 * $x, 0, $minOrder * 2, 10, 4, 0],
                ['Try Again', 'none', 'amount', 0, 0, 0, 7, 18, 0],
                ['10% Cashback', 'cashback', 'percentage', 10, 100 * $x, $minOrder, 7, 8, 0],
            ];
            foreach ($segments as $i => [$label, $type, $vt, $value, $max, $min, $days, $weight, $limit]) {
                DB::table('spin_wheel_segments')->updateOrInsert(['campaign_id' => $campaignId, 'label' => $label], [
                    'module_id' => $module->id, 'reward_type' => $type, 'value_type' => $vt, 'value' => $value, 'max_amount' => $max,
                    'min_order_amount' => $min, 'validity_days' => $days, 'weight' => $weight, 'winner_limit' => $limit,
                    'color' => self::COLORS[$i], 'status' => 1, 'sort' => $i,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            // segments of an older demo run that are no longer in the list
            DB::table('spin_wheel_segments')->where('campaign_id', $campaignId)->whereNotIn('label', array_column($segments, 0))->delete();
            // weights above are relative; the panel shows chances out of 100 % (100 % = 10000)
            \App\Support\RewardChances::normalizeSpinCampaign($campaignId);

            // Scratch cards: 10 rewards (trigger = wallet recharge, order, or both)
            $cards = [
                ['2% back on your recharge', 'recharge', 'wallet', 'percentage', 2, 50 * $x, 0, 7, 20],
                ['5% back on your recharge', 'recharge', 'wallet', 'percentage', 5, 100 * $x, 0, 7, 6],
                [$cur . (20 * $x) . ' recharge bonus', 'recharge', 'wallet', 'amount', 20 * $x, 0, 0, 7, 10],
                ['3% back on your order', 'order', 'wallet', 'percentage', 3, 60 * $x, 0, 7, 16],
                [$cur . (30 * $x) . ' in your wallet', 'order', 'wallet', 'amount', 30 * $x, 0, 0, 7, 10],
                [$word . ': 10% off next order', 'order', 'promo_code', 'percentage', 10, 100 * $x, $minOrder, 10, 10],
                [$word . ': ' . $cur . (50 * $x) . ' off', 'both', 'promo_code', 'amount', 50 * $x, 0, $minOrder * 2, 14, 8],
                [$word . ': 15% off weekend deal', 'both', 'promo_code', 'percentage', 15, 120 * $x, $minOrder, 3, 4],
                [$cur . (10 * $x) . ' cashback', 'both', 'wallet', 'amount', 10 * $x, 0, 0, 7, 12],
                ['Better luck next time', 'both', 'none', 'amount', 0, 0, 0, 7, 14],
            ];
            foreach ($cards as [$title, $trigger, $type, $vt, $value, $max, $min, $days, $weight]) {
                DB::table('scratch_card_rewards')->updateOrInsert(['module_id' => $module->id, 'title' => $title], [
                    'trigger' => $trigger, 'reward_type' => $type, 'value_type' => $vt, 'value' => $value, 'max_amount' => $max,
                    'min_order_amount' => $min, 'validity_days' => $days, 'weight' => $weight, 'status' => 1,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            \App\Support\RewardChances::normalizeScratch((int) $module->id);
            $this->command?->info("Module {$module->id} ({$module->name}): wheel campaign" . ($live ? ' (off: another campaign is live)' : ' (live)') . ' with 10 segments, 10 scratch card rewards');
        }
    }

    private function theme(string $name): array
    {
        $n = strtolower($name);
        foreach (['pharma' => 'pharmacy', 'food' => 'food', 'restaurant' => 'food', 'commerce' => 'ecommerce', 'shop' => 'ecommerce', 'grocer' => 'grocery'] as $needle => $key) {
            if (str_contains($n, $needle)) {
                return self::THEMES[$key];
            }
        }
        return [ucfirst($name) ?: 'Store', 299, 1, 'royal', 'SPIN'];
    }
}
