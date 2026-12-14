<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\V1\OnboardingController;
use Illuminate\Console\Command;

class OffboardingAutoDeactivate extends Command
{
    protected $signature = 'hrm:offboarding-deactivate';

    protected $description = 'Automatically revoke access and deactivate employees on their last working day';

    public function handle(OnboardingController $controller): int
    {
        $res = $controller->runAutoDeactivation();
        $data = $res->getData(true);
        $this->info('Auto-deactivated accounts: '.($data['deactivated_count'] ?? 0));

        return self::SUCCESS;
    }
}
