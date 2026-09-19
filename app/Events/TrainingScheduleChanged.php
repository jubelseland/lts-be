<?php

namespace App\Events;

use App\Models\TrainingSession;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TrainingScheduleChanged
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public TrainingSession $session,
        public string $action,
    ) {}
}
