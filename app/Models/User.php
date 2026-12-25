<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

/**
 * Benutzer des Admin-Backends. Die Anmeldung erfolgt ausschließlich per
 * OpenID Connect; Name, E-Mail und Gruppen werden bei jedem Login vom IdP
 * übernommen.
 *
 * @property list<string>|null $oidc_groups
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'oidc_sub',
        'name',
        'email',
        'last_login_at',
        'oidc_groups',
    ];

    /** @var list<string> */
    protected $hidden = [
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_login_at' => 'datetime',
            'oidc_groups' => 'array',
        ];
    }

    /**
     * Gruppen beim Identity Provider, Stand der letzten Anmeldung.
     *
     * @return list<string>
     */
    public function oidcGroups(): array
    {
        return array_map('strval', $this->oidc_groups ?? []);
    }

    public function isAdmin(): bool
    {
        /** @var list<string> $admins */
        $admins = config('calendar.auth.oidc.admin_groups');

        return $admins === [] || array_intersect($admins, $this->oidcGroups()) !== [];
    }

    public function getAuthPassword(): string
    {
        return '';
    }

    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn (string $name) => Str::of($name)->substr(0, 1)->upper())
            ->implode('');
    }
}
