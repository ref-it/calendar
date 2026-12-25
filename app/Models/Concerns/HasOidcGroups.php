<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Datensätze, die neben Admins auch Mitglieder der verknüpften OIDC-Gruppen
 * verwalten dürfen.
 *
 * @property list<string>|null $oidc_groups
 */
trait HasOidcGroups
{
    public function initializeHasOidcGroups(): void
    {
        $this->mergeCasts(['oidc_groups' => 'array']);
        $this->mergeFillable(['oidc_groups']);
        $this->makeHidden('oidc_groups');
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeManageableBy(Builder $query, User $user): void
    {
        if ($user->isAdmin()) {
            return;
        }

        $query->where(function (Builder $query) use ($user) {
            $query->whereRaw('1 = 0');

            foreach ($user->oidcGroups() as $group) {
                $query->orWhereJsonContains('oidc_groups', $group);
            }
        });
    }

    public function isManageableBy(User $user): bool
    {
        return $user->isAdmin() || array_intersect($this->oidc_groups ?? [], $user->oidcGroups()) !== [];
    }
}
