<?php

namespace App\Models\Concerns;

use App\Models\OperatorPushToken;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait ReceivesOperatorPush
{
    /** @return MorphMany<OperatorPushToken, $this> */
    public function pushTokens(): MorphMany
    {
        return $this->morphMany(OperatorPushToken::class, 'owner');
    }
}
