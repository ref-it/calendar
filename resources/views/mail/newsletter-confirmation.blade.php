@extends('mail.layout', ['title' => 'Newsletter bestätigen', 'titleEn' => 'Confirm newsletter'])

@section('content')
    <tr>
        <td style="padding: 16px;">
            <div class="text" style="max-width: 800px; margin: 0 auto;">
                <p>Bitte bestätige, dass du unseren Newsletter bekommen möchtest: <a href="{{ $url }}" style="color: #27272a;">Anmeldung bestätigen</a>. Wenn du dich nicht angemeldet hast, ignoriere diese E-Mail einfach.</p>
                <p lang="en">Please confirm that you would like to receive our newsletter: <a href="{{ $url }}" style="color: #27272a;">confirm subscription</a>. If you did not sign up, simply ignore this email.</p>
            </div>
        </td>
    </tr>
@endsection
