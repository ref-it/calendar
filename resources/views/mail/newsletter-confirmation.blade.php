@extends('mail.layout', ['title' => __('newsletter.mail.confirm', locale: 'de'), 'titleEn' => __('newsletter.mail.confirm', locale: 'en')])

@section('content')
    <tr>
        <td style="padding: 16px;">
            <div class="text" style="max-width: 800px; margin: 0 auto;">
                @foreach (['de', 'en'] as $locale)
                    <p lang="{{ $locale }}" style="margin: {{ $loop->first ? 0 : '12px' }} 0 0;">{{ __('newsletter.mail.confirm_text', locale: $locale) }} <a href="{{ $url }}" style="color: #27272a;">{{ __('newsletter.confirm', locale: $locale) }}</a>. {{ __('newsletter.mail.ignore', locale: $locale) }}</p>
                @endforeach
            </div>
        </td>
    </tr>
@endsection
