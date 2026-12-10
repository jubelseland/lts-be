<?php

return [
    'writes_enabled' => (bool) env('PHONE_REGISTRY_WRITES_ENABLED', false),
    'default_region' => env('PHONE_REGISTRY_DEFAULT_REGION', 'ID'),
];
