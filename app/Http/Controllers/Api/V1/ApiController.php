<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ApiControllerSupport;
use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;

abstract class ApiController extends Controller
{
    use ApiControllerSupport;
    use ApiResponse;
}
