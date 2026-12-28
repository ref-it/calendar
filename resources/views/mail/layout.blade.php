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
            }
        </style>
    </head>
    <body class="page" style="margin: 0; padding: 0; background-color: #ffffff; color: #27272a; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', 'Noto Sans', Arial, sans-serif; font-size: 16px; line-height: 1.5;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse: collapse;">
            <tr>
                <td class="bar" align="center" style="padding: 24px 16px; background-color: #27272a; color: #ffcc00;">
                    <h1 style="margin: 0 0 8px; font-size: 22px; line-height: 1.3; color: #ffcc00;">{{ $title }}</h1>
                    <div lang="en" style="font-size: 18px; line-height: 1.3; color: #ffcc00;">{{ $titleEn }}</div>
                </td>
            </tr>
            @yield('content')
            <tr>
                <td class="bar" align="center" style="padding: 24px 16px; background-color: #27272a; color: #ffffff; font-size: 14px;">
                    {{ $organization }}<br>
                    <a href="{{ $website }}" style="color: #ffffff;">{{ preg_replace('#^https?://|/$#', '', $website) }}</a>
                    @yield('footer')
                </td>
            </tr>
        </table>
    </body>
</html>
