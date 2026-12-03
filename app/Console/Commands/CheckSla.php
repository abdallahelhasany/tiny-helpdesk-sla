<?php

namespace App\Console\Commands;

use App\Services\SlaMonitor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('helpdesk:check-sla')]
#[Description('Mark tickets approaching or past their SLA targets and fire the matching events')]
class CheckSla extends Command
{
    public function handle(SlaMonitor $monitor): int
    {
        $result = $monitor->scan();
        $this->info(sprintf('Checked %d open tickets: %d warnings, %d breaches.', $result['checked'], $result['warnings'], $result['breaches']));

        return self::SUCCESS;
    }
}
