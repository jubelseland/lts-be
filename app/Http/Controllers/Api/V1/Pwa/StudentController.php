<?php

namespace App\Http\Controllers\Api\V1\Pwa;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Api\V1\Concerns\StudentPwaEndpoints;

final class StudentController extends ApiController
{
    use StudentPwaEndpoints;
}
