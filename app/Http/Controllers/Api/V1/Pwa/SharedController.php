<?php

namespace App\Http\Controllers\Api\V1\Pwa;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Api\V1\Concerns\SharedPwaEndpoints;

final class SharedController extends ApiController
{
    use SharedPwaEndpoints;
}
