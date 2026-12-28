<?php

namespace App\Http\Controllers;

use App\Models\NewsletterSubscriber;
use App\Support\Captcha;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Links aus den E-Mails. Bestätigt und abgemeldet wird erst per Knopfdruck,
 * weil Virenscanner Links in E-Mails vorab aufrufen.
 */
class NewsletterController extends Controller
{
    public function captcha(Captcha $captcha): JsonResponse
    {
        return response()->json($captcha->challenge()->toArray())->header('Cache-Control', 'no-store');
    }

    public function show(NewsletterSubscriber $subscriber): View
    {
        return $this->view($subscriber->confirmed_at ? 'confirmed' : 'pending', $subscriber);
    }

    public function confirm(NewsletterSubscriber $subscriber): View
    {
        $subscriber->confirm();

        return $this->view('confirmed', $subscriber);
    }

    public function unsubscribe(string $token): Response
    {
        NewsletterSubscriber::query()->where('token', $token)->where('can_unsubscribe', true)->delete();
        $subscriber = NewsletterSubscriber::query()->where('token', $token)->first();

        return $subscriber === null
            ? response($this->view('unsubscribed'))
            : response($this->view('confirmed', $subscriber), 403);
    }

    private function view(string $state, ?NewsletterSubscriber $subscriber = null): View
    {
        return view('newsletter.subscription', ['state' => $state, 'subscriber' => $subscriber]);
    }
}
