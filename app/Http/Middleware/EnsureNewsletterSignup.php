<?php

namespace App\Http\Middleware;

use App\Models\NewsletterSubscriber;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNewsletterSignup
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(NewsletterSubscriber::signupEnabled(), 404);

        return $next($request);
    }
}
