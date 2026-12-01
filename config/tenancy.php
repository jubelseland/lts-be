<?php

$applicationHost = parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST);
$defaultBaseDomain = is_string($applicationHost) && filter_var($applicationHost, FILTER_VALIDATE_IP)
    ? 'localhost'
    : (is_string($applicationHost) && $applicationHost !== '' ? $applicationHost : 'localhost');

return [
    'base_domain' => env('TENANT_BASE_DOMAIN', $defaultBaseDomain),
];
