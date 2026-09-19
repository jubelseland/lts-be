<?php

namespace App\Http\Controllers\Api\V1\Pwa;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Api\V1\Concerns\AdminPwaEndpoints;

final class AdminController extends ApiController
{
    use AdminPwaEndpoints;
}
