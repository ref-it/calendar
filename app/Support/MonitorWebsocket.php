<?php

namespace App\Support;

/**
 * Öffentliche Adresse des Reverb-Servers für die Anzeige der Monitore.
 */
class MonitorWebsocket
{
    /**
     * @return array{key: string, host: string, port: int, tls: bool}|null
     */
    public static function config(): ?array
    {
        $key = config('calendar.monitors.websocket.key');

        if (config('broadcasting.default') !== 'reverb' || ! is_string($key) || $key === '') {
            return null;
        }

        $url = parse_url((string) config('app.url')) ?: [];
        $scheme = config('calendar.monitors.websocket.scheme') ?: ($url['scheme'] ?? 'https');

        return [
            'key' => $key,
            'host' => (string) (config('calendar.monitors.websocket.host') ?: ($url['host'] ?? 'localhost')),
            'port' => (int) (config('calendar.monitors.websocket.port') ?: ($url['port'] ?? ($scheme === 'https' ? 443 : 80))),
            'tls' => $scheme === 'https',
        ];
    }

    public static function origin(): ?string
    {
        $config = self::config();

        return $config ? ($config['tls'] ? 'wss' : 'ws').'://'.$config['host'].':'.$config['port'] : null;
    }
}
