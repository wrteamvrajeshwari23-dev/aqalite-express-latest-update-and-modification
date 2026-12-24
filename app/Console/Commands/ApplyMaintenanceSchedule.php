<?php

namespace App\Console\Commands;

use App\Support\MaintenanceMode;
use Illuminate\Console\Command;

class ApplyMaintenanceSchedule extends Command
{
    protected $signature = 'maintenance:apply';

    protected $description = 'Turn website / app maintenance mode on at its scheduled start and off at its scheduled end';

    public function handle()
    {
        $changes = MaintenanceMode::apply();
        foreach ($changes as $channel => $state) {
            $this->info("{$channel}: maintenance {$state}");
        }
        if (!$changes) {
            $this->line('No change.');
        }
        return self::SUCCESS;
    }
}
