@if (auth()->user()->isAdmin())
    <flux:input wire:model="oidc_groups" :label="__('admin.oidc.groups')" placeholder="fachschaft-et, bar-team"
        :description:trailing="$description ?? __('admin.oidc.groups_hint')" />
@else
    <flux:checkbox.group wire:model="oidc_group_choices" :label="__('admin.oidc.managed_by')"
        :description="__('admin.oidc.managed_by_hint')">
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach (auth()->user()->oidcGroups() as $group)
                <flux:checkbox :value="$group" :label="$group" />
            @endforeach
        </div>
    </flux:checkbox.group>
@endif
