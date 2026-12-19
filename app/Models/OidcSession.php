<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Session;

/**
 * Laravel-Sitzung zu einer Sitzung beim Identity Provider (Claim sid).
 *
 * @property int $id
 * @property string $sid
 * @property string $session_id
 * @property int $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class OidcSession extends Model
{
    protected $fillable = ['sid', 'session_id', 'user_id'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Beendet die Laravel-Sitzungen der gefundenen Einträge und entfernt diese.
     *
     * @param  Builder<self>  $query
     * @return int Anzahl der beendeten Sitzungen
     */
    public static function terminate(Builder $query): int
    {
        $handler = Session::getHandler();
        $count = 0;

        foreach ($query->get() as $entry) {
            $handler->destroy($entry->session_id);
            $entry->delete();
            $count++;
        }

        return $count;
    }

    /**
     * Entfernt Einträge, deren Laravel-Sitzung abgelaufen ist.
     */
    public static function prune(): int
    {
        $handler = Session::getHandler();
        $lifetime = (int) config('session.lifetime');

        return self::query()
            ->where('updated_at', '<', now()->subMinutes($lifetime))
            ->get()
            ->filter(fn (self $entry) => $handler->read($entry->session_id) === '')
            ->each(fn (self $entry) => $entry->delete())
            ->count();
    }
}
