<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $email
 * @property string $token
 * @property Carbon|null $confirmed_at
 * @property bool $can_unsubscribe
 * @property string|null $last_issue Montag der zuletzt verschickten Woche (Y-m-d)
 * @property Carbon|null $created_at
 */
class NewsletterSubscriber extends Model
{
    /** Unbestätigte Anmeldungen werden nach so vielen Tagen gelöscht. */
    public const CONFIRM_DAYS = 7;

    /** Ohne Kommentare, Anführungszeichen und Steuerzeichen, die im Mailversand gefährlich sein können */
    public const EMAIL_RULES = ['required', 'string', 'max:255', 'not_regex:/[\s\x00-\x1F\x7F"\\\\()<>\[\]]/', 'email:filter'];

    protected $fillable = ['email', 'confirmed_at', 'can_unsubscribe', 'last_issue'];

    protected $attributes = ['can_unsubscribe' => true];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime', 'can_unsubscribe' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (NewsletterSubscriber $subscriber) {
            $subscriber->token = Str::random(40);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    /**
     * @param  Builder<NewsletterSubscriber>  $query
     */
    public function scopeConfirmed(Builder $query): void
    {
        $query->whereNotNull('confirmed_at');
    }

    public function confirm(): void
    {
        if ($this->confirmed_at === null) {
            $this->update(['confirmed_at' => now()]);
        }
    }

    /** Ob sich Besucher selbst anmelden können */
    public static function signupEnabled(): bool
    {
        return config('calendar.newsletter.enabled') && config('calendar.newsletter.signup');
    }

    /** Mit APP_URL statt des Hosts der Anfrage, der sich fälschen lässt */
    public function url(string $route = 'newsletter.show'): string
    {
        return rtrim((string) config('app.url'), '/').route($route, $this, false);
    }

    public static function prune(): int
    {
        return self::query()
            ->whereNull('confirmed_at')
            ->where('updated_at', '<', now()->subDays(self::CONFIRM_DAYS))
            ->toBase()
            ->delete();
    }
}
