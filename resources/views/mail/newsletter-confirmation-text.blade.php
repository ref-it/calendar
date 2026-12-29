@foreach (['de', 'en'] as $locale)
{!! __('newsletter.mail.confirm_text', locale: $locale) !!} {!! $url !!}

{!! __('newsletter.mail.ignore', locale: $locale) !!}

@endforeach
