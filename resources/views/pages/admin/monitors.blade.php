<?php

use App\Livewire\Attributes\TranslatedTitle;
use App\Models\Monitor;
use App\Models\User;
use App\Support\Locale;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

new #[TranslatedTitle('common.monitors')] class extends Component {
    /**
     * @return Collection<int, Monitor>
     */
    #[Computed]
    public function monitors(): Collection
    {
        return Monitor::query()->manageableBy($this->user())->orderBy('name')->get();
    }

    public function regenerate(int $id): void
    {
        $monitor = Monitor::manageableBy($this->user())->findOrFail($id);
        $monitor->notify();
        $monitor->token = Monitor::newToken();
        $monitor->saveQuietly();

        Flux::modal('regenerate-monitor-'.$id)->close();
        Flux::toast(text: __('admin.monitors.address_renewed', ['name' => $monitor->name]));
    }

    public function delete(int $id): void
    {
        $monitor = Monitor::manageableBy($this->user())->findOrFail($id);
        $monitor->delete();

        Flux::modal('delete-monitor-'.$id)->close();
        Flux::toast(text: __('admin.monitors.deleted', ['name' => $monitor->name]));
    }

    private function user(): User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : abort(403);
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('common.monitors') }}</flux:heading>
            <flux:subheading>{{ __('admin.monitors.intro') }}</flux:subheading>
        </div>

        @if (auth()->user()->isAdmin() || auth()->user()->oidcGroups() !== [])
            <flux:button :href="route('admin.monitors.create')" wire:navigate variant="primary" icon="plus">{{ __('admin.monitors.create') }}</flux:button>
        @endif
    </div>

    @if ($this->monitors->isEmpty())
        <flux:callout icon="info" :heading="__('admin.monitors.empty')" />
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('admin.monitors.monitor') }}</flux:table.column>
                <flux:table.column>{{ __('admin.monitors.contents') }}</flux:table.column>
                <flux:table.column>{{ __('admin.monitors.last_seen') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($this->monitors as $monitor)
                    <flux:table.row :key="$monitor->id">
                        <flux:table.cell>
                            <a href="{{ route('admin.monitors.edit', $monitor->id) }}" wire:navigate class="font-medium text-zinc-800 hover:underline dark:text-white">{{ $monitor->name }}</a>
                            <div class="text-xs text-zinc-500">{{ __("common.theme_{$monitor->theme}") }}, {{ Locale::NAMES[$monitor->locale] ?? $monitor->locale }}, {{ trans_choice('admin.monitors.seconds_per_slide', $monitor->slide_duration) }}</div>
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex max-w-xl flex-wrap gap-1">
                                @foreach ($monitor->slides as $slide)
                                    <flux:badge size="sm">{{ __("admin.monitors.slides.{$slide}") }}</flux:badge>
                                @endforeach
                                @if ($monitor->nina_ars)
                                    <flux:badge size="sm" color="amber" icon="triangle-exclamation-point">{{ __('admin.monitors.warnings') }}</flux:badge>
                                @endif
                            </div>
                        </flux:table.cell>
                        <flux:table.cell>
                            @if ($monitor->last_seen_at && $monitor->last_seen_at->gt(now()->subMinutes(10)))
                                <flux:badge size="sm" color="green" icon="monitor">{{ __('admin.monitors.online') }}</flux:badge>
                            @elseif ($monitor->last_seen_at)
                                <span title="{{ $monitor->last_seen_at->isoFormat('LLL') }}">{{ $monitor->last_seen_at->diffForHumans() }}</span>
                            @else
                                <flux:text>{{ __('admin.monitors.never_seen') }}</flux:text>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:dropdown>
                                <flux:button size="sm" icon="ellipsis-vertical" :aria-label="__('common.actions_for', ['name' => $monitor->name])" />
                                <flux:menu>
                                    <flux:menu.item icon="pencil" :href="route('admin.monitors.edit', $monitor->id)" wire:navigate>{{ __('common.edit') }}</flux:menu.item>
                                    <flux:menu.item icon="external-link" :href="$monitor->url()" target="_blank">{{ __('admin.monitors.open') }}</flux:menu.item>
                                    <flux:modal.trigger :name="'regenerate-monitor-'.$monitor->id">
                                        <flux:menu.item icon="refresh-cw">{{ __('admin.monitors.renew') }}</flux:menu.item>
                                    </flux:modal.trigger>
                                    <flux:modal.trigger :name="'delete-monitor-'.$monitor->id">
                                        <flux:menu.item icon="trash" variant="danger">{{ __('common.delete') }}</flux:menu.item>
                                    </flux:modal.trigger>
                                </flux:menu>
                            </flux:dropdown>

                            <flux:modal :name="'regenerate-monitor-'.$monitor->id" class="min-w-[22rem] whitespace-normal">
                                <div class="space-y-6 text-start">
                                    <div>
                                        <flux:heading size="lg">{{ __('admin.monitors.renew_heading') }}</flux:heading>
                                        <flux:text class="mt-2">{{ __('admin.monitors.renew_text', ['name' => $monitor->name]) }}</flux:text>
                                    </div>
                                    <div class="flex gap-2">
                                        <flux:spacer />
                                        <flux:button variant="primary" icon="refresh-cw" wire:click="regenerate({{ $monitor->id }})">{{ __('admin.monitors.renew_confirm') }}</flux:button>
                                    </div>
                                </div>
                            </flux:modal>

                            <flux:modal :name="'delete-monitor-'.$monitor->id" class="min-w-[22rem] whitespace-normal">
                                <div class="space-y-6 text-start">
                                    <div>
                                        <flux:heading size="lg">{{ __('admin.monitors.delete_heading') }}</flux:heading>
                                        <flux:text class="mt-2">{{ __('admin.monitors.delete_text', ['name' => $monitor->name]) }}</flux:text>
                                    </div>
                                    <div class="flex gap-2">
                                        <flux:spacer />
                                        <flux:button variant="danger" icon="trash" wire:click="delete({{ $monitor->id }})">{{ __('common.delete') }}</flux:button>
                                    </div>
                                </div>
                            </flux:modal>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</div>
