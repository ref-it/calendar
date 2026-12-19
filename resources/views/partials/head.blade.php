<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta name="map-style" content="{{ config('calendar.map_style') }}" />
<meta name="theme-color" content="#27272a" />
@include('partials.favicon')

<title>{{ filled($title ?? null) ? $title.' – '.config('app.name') : config('app.name') }}</title>


@vite(['resources/css/app.css', 'resources/js/app.js', ...($scripts ?? [])])
@fluxAppearance(['nonce' => Vite::cspNonce()])
