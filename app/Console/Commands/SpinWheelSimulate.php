<?php

namespace App\Console\Commands;

use App\Models\SpinWheelCampaign;
use App\Services\RewardService;
use App\Services\SpinWheelService;
use Illuminate\Console\Command;

/**
 * Checks the prize chances of a spin wheel campaign: runs the real weighted pick many times on the saved weights and
 * compares each prize's share with its set chance. Read-only: no spin, wallet money or promo code is created.
 */
class SpinWheelSimulate extends Command
{
    protected $signature = 'spin-wheel:simulate {campaign : Campaign id (see the number in its edit page URL)} {--spins=100000}';
    protected $description = 'Compare a spin wheel campaign\'s prize chances with the results of many simulated picks (changes nothing).';

    public function handle(): int
    {
        $c = SpinWheelCampaign::withoutGlobalScope('module')->find((int) $this->argument('campaign'));
        if (!$c) {
            $this->error('Campaign not found.');
            return self::FAILURE;
        }
        $segments = SpinWheelService::activeSegments($c)->values();
        $total = (int) $segments->sum(fn ($s) => max(0, (int) $s->weight));
        if ($total <= 0) {
            $this->error('The active prizes have no chance set.');
            return self::FAILURE;
        }
        $spins = max(1000, min(1000000, (int) $this->option('spins')));
        $got = [];
        for ($i = 0; $i < $spins; $i++) {
            $id = RewardService::pick($segments)->id;
            $got[$id] = ($got[$id] ?? 0) + 1;
        }

        $this->info("{$c->name}: {$spins} simulated spins, total weight {$total}" . ($total === 10000 ? ' (100%)' : ' (not 10000, chances are relative)'));
        $rows = $segments->map(function ($s) use ($got, $total, $spins) {
            $set = max(0, (int) $s->weight) / $total;
            $n = $got[$s->id] ?? 0;
            $sd = sqrt($spins * $set * (1 - $set));
            $z = $sd > 0 ? ($n - $spins * $set) / $sd : 0;
            return [$s->id, $s->label, $s->reward_type, $s->weight, number_format($set * 100, 2) . '%', number_format($n / $spins * 100, 2) . '%',
                number_format($z, 2), $s->winner_limit > 0 ? $s->winner_limit : '-'];
        });
        $this->table(['Id', 'Prize', 'Type', 'Weight', 'Set chance', 'Got', 'z', 'Winner limit'], $rows->all());
        $this->line('z between -3 and 3 is normal. Winner limits and the daily wallet budget are not applied here.');

        return self::SUCCESS;
    }
}
