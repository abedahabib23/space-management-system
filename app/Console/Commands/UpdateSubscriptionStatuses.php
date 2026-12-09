<?php

namespace App\Console\Commands;

use App\Services\SubscriptionService;
use Illuminate\Console\Command;

class UpdateSubscriptionStatuses extends Command
{
    protected $signature = 'subscriptions:update-statuses';

    protected $description = 'Activate scheduled subscriptions that have started and expire active ones that have ended';

    public function handle(SubscriptionService $subscriptionService): int
    {
        $result = $subscriptionService->updateStatuses();

        $this->info("Activated {$result['activated']}, expired {$result['expired']}.");

        return self::SUCCESS;
    }
}
