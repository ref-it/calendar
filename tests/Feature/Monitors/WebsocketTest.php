<?php

use App\Support\MonitorWebsocket;

test('reverb is locked down by default', function () {
    $app = config('reverb.apps.apps.0');

    expect(config('reverb.servers.reverb.host'))->toBe('127.0.0.1')
        ->and($app['allowed_origins'])->toBe([parse_url(config('app.url'), PHP_URL_HOST)])
        ->and($app['accept_client_events_from'])->toBe('none')
        ->and($app['max_channels_per_connection'])->toBe(5)
        ->and($app['rate_limiting']['enabled'])->toBeTrue();
});

test('the websocket address defaults to the app url', function () {
    config([
        'app.url' => 'https://kalender.example.org',
        'broadcasting.default' => 'reverb',
        'calendar.monitors.websocket.key' => 'oeffentlich',
    ]);

    expect(MonitorWebsocket::config())->toBe(['key' => 'oeffentlich', 'host' => 'kalender.example.org', 'port' => 443, 'tls' => true])
        ->and(MonitorWebsocket::origin())->toBe('wss://kalender.example.org:443');

    config(['broadcasting.default' => 'null']);
    expect(MonitorWebsocket::config())->toBeNull();
});
