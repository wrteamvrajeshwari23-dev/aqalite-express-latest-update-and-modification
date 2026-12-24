<?php

namespace App\Console\Commands;

use App\Services\Plugin\PluginInstaller;
use Illuminate\Console\Command;

/** Re-checks add-on purchase codes with the WRTeam Validator (daily; each code at most every plugins.recheck_days). */
class VerifyPluginLicencesCommand extends Command
{
    protected $signature = 'plugins:verify-licences {--slug=} {--force}';
    protected $description = 'Check the purchase codes of installed add-ons again';

    public function handle(PluginInstaller $installer): int
    {
        foreach ($installer->recheck($this->option('slug') ?: null, (bool) $this->option('force')) as $slug => $state) {
            $this->line($slug . ': ' . $state);
        }
        return self::SUCCESS;
    }
}
