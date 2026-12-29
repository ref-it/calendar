@php
    $organization = config('calendar.newsletter.organization') ?: config('app.name');
    $website = config('calendar.newsletter.website') ?: config('app.url');
@endphp
<!DOCTYPE html>
<html lang="de">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="color-scheme" content="light dark">
        <meta name="supported-color-schemes" content="light dark">
        <title>{{ $title }}</title>
        <style>
            @media (prefers-color-scheme: dark) {
                .page { background-color: #27272a !important; color: #ffffff !important; }
                .bar { background-color: #18181b !important; color: #ffffff !important; }
                .line { border-color: #3f3f46 !important; }
                .text, .text a { color: #ffffff !important; }
                .muted { color: #d4d4d8 !important; }
                .button { border-color: #52525b !important; }
            }
        </style>
    </head>
    <body class="page" style="margin: 0; padding: 0; background-color: #ffffff; color: #27272a; font-family: 'Adwaita Sans', Inter, system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', 'Noto Sans', Arial, sans-serif; font-size: 14px; line-height: 1.7;">
        @isset($preview)
            {{-- Die Füllzeichen halten den Anfang der Mail aus der Vorschau heraus --}}
            <div style="display: none; max-height: 0; overflow: hidden;">{{ $preview }}{!! str_repeat('&#847;&zwnj;&nbsp;', 80) !!}</div>
        @endisset
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse: collapse;">
            <tr>
                <td class="bar" align="center" style="padding: 24px 16px; border-bottom: 4px solid #ffd700; background-color: #27272a; color: #ffffff;">
                    <h1 style="margin: 0 0 4px; font-size: 22px; line-height: 1.3;">{{ $title }}</h1>
                    <div lang="en" style="font-size: 16px; line-height: 1.3;">{{ $titleEn }}</div>
                </td>
            </tr>
            @yield('content')
            <tr>
                <td class="bar" align="center" style="padding: 8px 0; background-color: #27272a; color: #ffffff; font-size: 12px;">
                    <a href="{{ $website }}" style="display: inline-block; padding: 13px 16px; color: #ffffff;">{{ $organization }}</a>
                    @yield('footer')
                </td>
            </tr>
        </table>
    </body>
</html>
