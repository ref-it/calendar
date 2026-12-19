{{-- Instanzspezifische Icons in public/ ablegen; fehlende Dateien werden nicht verlinkt. --}}
@if (file_exists(public_path('favicon.ico')))
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
@endif
@if (file_exists(public_path('favicon.png')))
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
@endif
@if (file_exists(public_path('favicon.svg')))
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
@endif
@if (file_exists(public_path('apple-touch-icon.png')))
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
@endif
