<?php

/*
|--------------------------------------------------------------------------
| Trusted reverse proxies
|--------------------------------------------------------------------------
|
| Comma separated list of proxy IP addresses / CIDR ranges whose X-Forwarded-For
| header may be trusted (e.g. "10.0.0.5,10.0.1.0/24"). Leave empty when the
| application is reached directly: forwarded headers are then ignored so that
| clients cannot spoof their IP address for attendance verification.
|
| Never use "*" unless EVERY request is guaranteed to pass through a proxy you control.
|
*/

$proxies = trim((string) env('TRUSTED_PROXIES', ''));

return [
    'proxies' => $proxies === '' ? null : $proxies,
];
