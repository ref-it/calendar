@if (auth()->user()->isAdmin())
    <flux:input wire:model="oidc_groups" :label="__('OIDC-Gruppen')" placeholder="fachschaft-et, bar-team"
        :description:trailing="$description ?? __('Kommagetrennt. Mitglieder dieser Gruppen beim Identity Provider dürfen das hier verwalten.')" />
@else
    <flux:checkbox.group wire:model="oidc_group_choices" :label="__('Verwaltet von')"
        :description="__('Mitglieder der ausgewählten Gruppen dürfen das hier verwalten.')">
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach (auth()->user()->oidcGroups() as $group)
                <flux:checkbox :value="$group" :label="$group" />
            @endforeach
        </div>
    </flux:checkbox.group>
@endif
