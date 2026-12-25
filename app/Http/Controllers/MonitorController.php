<?php

namespace App\Http\Controllers;

use App\Models\Monitor;
use App\Services\Monitors\MonitorData;
use App\Support\MonitorWebsocket;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\App;

/**
 * Anzeige eines Monitors über seine geheime Adresse.
 */
class MonitorController extends Controller
{
    public function show(Monitor $monitor): View
    {
        App::setLocale(Monitor::supportedLocale($monitor->locale));

        return view('monitor', [
            'monitor' => $monitor,
            'config' => [
                'name' => $monitor->name,
                'theme' => $monitor->theme,
                'translations' => $monitor->translations(),
                'dataUrl' => route('monitors.data', $monitor),
                'channel' => $monitor->channel(),
                'version' => MonitorData::version(),
                'websocket' => MonitorWebsocket::config(),
            ],
        ]);
    }

    public function data(Monitor $monitor, MonitorData $data): JsonResponse
    {
        Monitor::query()->whereKey($monitor->id)->update(['last_seen_at' => now()]);

        return response()->json($data->for($monitor))->header('Cache-Control', 'no-store');
    }
}
