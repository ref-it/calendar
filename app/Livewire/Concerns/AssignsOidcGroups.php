<?php

namespace App\Livewire\Concerns;

use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * Formularfeld für die OIDC-Gruppen eines Datensatzes: Admins tragen beliebige
 * Gruppen ein, alle anderen wählen aus ihren eigenen. Gruppen, in denen sie
 * nicht Mitglied sind, bleiben dabei unverändert.
 */
trait AssignsOidcGroups
{
    public string $oidc_groups = '';

    /** @var list<string> */
    public array $oidc_group_choices = [];

    protected function user(): User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : abort(403);
    }

    /**
     * @param  list<string>|null  $groups
     */
    protected function fillOidcGroups(?array $groups, bool $exists): void
    {
        $this->oidc_groups = implode(', ', $groups ?? []);
        $this->oidc_group_choices = $exists
            ? array_values(array_intersect($this->user()->oidcGroups(), $groups ?? []))
            : $this->user()->oidcGroups();
    }

    /**
     * @return array<string, mixed>
     */
    protected function oidcGroupRules(): array
    {
        if ($this->user()->isAdmin()) {
            return ['oidc_groups' => ['nullable', 'string', 'max:2000']];
        }

        return [
            'oidc_group_choices' => ['array', 'min:1'],
            'oidc_group_choices.*' => ['string', Rule::in($this->user()->oidcGroups())],
        ];
    }

    /**
     * @param  list<string>|null  $current
     * @return list<string>|null
     */
    protected function resolveOidcGroups(?array $current): ?array
    {
        $user = $this->user();

        $groups = $user->isAdmin()
            ? array_map('trim', explode(',', $this->oidc_groups))
            : [
                ...array_diff($current ?? [], $user->oidcGroups()),
                ...array_intersect($user->oidcGroups(), $this->oidc_group_choices),
            ];

        $groups = array_values(array_unique(array_filter($groups, fn (string $group) => $group !== '')));

        return $groups === [] ? null : $groups;
    }
}
