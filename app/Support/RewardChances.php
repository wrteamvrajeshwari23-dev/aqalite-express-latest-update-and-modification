<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Reward chances are entered in the admin panel as a percentage (out of 100 %) and stored in the existing integer
 * `weight` column as hundredths of a percent: 100 % = 10000, 12.5 % = 1250. The pick itself is unchanged (weight ÷
 * total weight), so a set that adds up to 100 % is picked at exactly the percentages shown. The apps never see weights.
 *
 * toBasisPoints() turns older free-form weights (10, 20, 3 ...) into that scale with the same odds; used once by the
 * 4.0.5 migration and by the demo seeder. Rows are only rescaled when the set is not already on the 10000 scale.
 */
class RewardChances
{
    public const FULL = 10000;

    /** Spin wheel: each campaign's active segments end up adding up to exactly 100 %; inactive ones keep their share. */
    public static function normalizeSpinCampaign(int $campaignId): void
    {
        $rows = DB::table('spin_wheel_segments')->where('campaign_id', $campaignId)->get(['id', 'weight', 'status']);
        $active = $rows->where('status', 1);
        $total = (int) $active->sum('weight');
        if ($total <= 0 || $total === self::FULL) {
            return;
        }
        $new = self::spread($active->pluck('weight', 'id')->all(), self::FULL);
        foreach ($rows->where('status', '!=', 1) as $r) {
            $new[$r->id] = (int) round($r->weight * self::FULL / $total);
        }
        self::write('spin_wheel_segments', $new);
    }

    /**
     * Scratch cards, per module. A card draws from the rewards for its own type (recharge or order) plus the "both"
     * ones, so both draws should add up to 100 %. The "both" rewards keep one shared value; recharge-only and
     * order-only rewards are then filled up so each draw adds up to 100 % with the same odds as before (as near as the
     * old weights allow: when both draws differ, the "both" rewards take the average of their two old chances).
     */
    public static function normalizeScratch(int $moduleId): void
    {
        $rows = DB::table('scratch_card_rewards')->where('module_id', $moduleId)->where('status', 1)->get(['id', 'trigger', 'weight']);
        $sum = fn ($t) => (int) $rows->whereIn('trigger', [$t, 'both'])->sum('weight');
        $r = $sum('recharge');
        $o = $sum('order');
        $hasR = $rows->where('trigger', 'recharge')->isNotEmpty();
        $hasO = $rows->where('trigger', 'order')->isNotEmpty();
        if (($r <= 0 && $o <= 0) || (($r === self::FULL || !$hasR) && ($o === self::FULL || !$hasO))) {
            return;
        }
        $both = $rows->where('trigger', 'both')->pluck('weight', 'id')->all();
        $shares = [];
        foreach ([$r, $o] as $t) {
            if ($t > 0) {
                $shares[] = $t;
            }
        }
        $bothScale = self::FULL / (array_sum($shares) / count($shares));
        $new = [];
        foreach ($both as $id => $w) {
            $new[$id] = (int) round($w * $bothScale);
        }
        $bothTotal = array_sum($new);
        foreach (['recharge' => $r, 'order' => $o] as $trigger => $oldTotal) {
            $own = $rows->where('trigger', $trigger)->pluck('weight', 'id')->all();
            if ($own) {
                $new += self::spread($own, max(0, self::FULL - $bothTotal));
            }
        }
        self::write('scratch_card_rewards', $new);
    }

    /** Shares $target out over $weights by their size, in whole units that add up to $target exactly. */
    private static function spread(array $weights, int $target): array
    {
        $sum = array_sum($weights);
        if ($sum <= 0) {
            return array_map(fn () => 0, $weights);
        }
        $out = [];
        $rest = [];
        foreach ($weights as $id => $w) {
            $exact = $w * $target / $sum;
            $out[$id] = (int) floor($exact);
            $rest[$id] = $exact - $out[$id];
        }
        arsort($rest);
        $left = $target - array_sum($out);
        foreach (array_keys($rest) as $id) {
            if ($left-- <= 0) {
                break;
            }
            $out[$id]++;
        }
        return $out;
    }

    private static function write(string $table, array $weights): void
    {
        foreach ($weights as $id => $w) {
            DB::table($table)->where('id', $id)->update(['weight' => max(0, (int) $w)]);
        }
    }
}
