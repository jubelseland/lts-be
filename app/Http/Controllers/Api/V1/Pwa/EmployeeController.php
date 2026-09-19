<?php

namespace App\Http\Controllers\Api\V1\Pwa;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Api\V1\Concerns\AdminPwaEndpoints;
use App\Http\Controllers\Api\V1\Concerns\EmployeePwaEndpoints;

final class EmployeeController extends ApiController
{
    use AdminPwaEndpoints;
    use EmployeePwaEndpoints;
}
