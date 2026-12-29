<?php

use App\Livewire\Attributes\TranslatedTitle;
use App\Livewire\Concerns\SortsTable;
use App\Models\NewsletterSubscriber;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[TranslatedTitle('common.newsletter')] class extends Component {
    use SortsTable;
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public string $email = '';

    public bool $canUnsubscribe = true;

    /** @return LengthAwarePaginator<int, NewsletterSubscriber> */
    #[Computed]
    public function subscribers(): LengthAwarePaginator
    {
        return $this->applySort(
            NewsletterSubscriber::query()->when($this->search !== '', fn ($q) => $q->whereLike('email', '%'.$this->search.'%')),
            fn ($q) => $q->orderBy('email'),
        )->orderBy('id')->paginate(50);
    }

    protected function sortable(): array
    {
        return ['email' => 'email', 'confirmed' => 'confirmed_at', 'unsubscribe' => 'can_unsubscribe'];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->reset('email', 'canUnsubscribe');
        $this->resetValidation();
        Flux::modal('subscriber-form')->show();
    }

    public function save(): void
    {
        $this->email = Str::lower(trim($this->email));
        $this->validate([
            'email' => [...NewsletterSubscriber::EMAIL_RULES, Rule::unique('newsletter_subscribers')->whereNotNull('confirmed_at')],
            'canUnsubscribe' => ['boolean'],
        ], [], ['email' => __('newsletter.email')]);

        NewsletterSubscriber::updateOrCreate(
            ['email' => $this->email],
            ['confirmed_at' => now(), 'can_unsubscribe' => $this->canUnsubscribe],
        );

        Flux::modal('subscriber-form')->close();
        Flux::toast(text: __('admin.newsletter.added'), variant: 'success');
    }

    public function toggleUnsubscribe(int $id): void
    {
        $subscriber = NewsletterSubscriber::findOrFail($id);
        $subscriber->update(['can_unsubscribe' => ! $subscriber->can_unsubscribe]);
    }

    public function delete(int $id): void
    {
        NewsletterSubscriber::findOrFail($id)->delete();

        Flux::modal('delete-subscriber-'.$id)->close();
        Flux::toast(text: __('admin.newsletter.deleted'));
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('common.newsletter') }}</flux:heading>
            <flux:subheading>{{ __('admin.newsletter.intro') }}</flux:subheading>
        </div>

        <flux:button wire:click="create" variant="primary" icon="plus">{{ __('admin.newsletter.create') }}</flux:button>
    </div>

    @if (! config('calendar.newsletter.enabled'))
        <flux:callout icon="info" :heading="__('admin.newsletter.disabled')" />
    @elseif (! NewsletterSubscriber::signupEnabled())
        <flux:callout icon="info" :heading="__('admin.newsletter.signup_disabled')" />
    @endif

    <flux:input wire:model.live.debounce.300ms="search" icon="search" :placeholder="__('admin.newsletter.search_placeholder')" :aria-label="__('admin.newsletter.search')" clearable />

    @if ($this->subscribers->total() === 0)
        <flux:callout icon="info" :heading="$search === '' ? __('admin.newsletter.empty') : __('common.no_results')" />
    @else
        <flux:table :paginate="$this->subscribers">
            <flux:table.columns>
                <x-sort-column column="email" :sort-by="$sortBy" :direction="$sortDirection">{{ __('newsletter.email') }}</x-sort-column>
                <x-sort-column column="confirmed" :sort-by="$sortBy" :direction="$sortDirection">{{ __('admin.newsletter.confirmed') }}</x-sort-column>
                <x-sort-column column="unsubscribe" :sort-by="$sortBy" :direction="$sortDirection">{{ __('admin.newsletter.can_unsubscribe') }}</x-sort-column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($this->subscribers as $subscriber)
                    <flux:table.row :key="$subscriber->id">
                        <flux:table.cell>{{ $subscriber->email }}</flux:table.cell>
                        <flux:table.cell>{{ $subscriber->confirmed_at?->format('d.m.Y') ?? __('admin.newsletter.pending') }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:switch :checked="$subscriber->can_unsubscribe" wire:click="toggleUnsubscribe({{ $subscriber->id }})" :aria-label="__('admin.newsletter.can_unsubscribe_for', ['email' => $subscriber->email])" />
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:modal.trigger :name="'delete-subscriber-'.$subscriber->id">
                                <flux:button size="sm" icon="trash" :aria-label="__('common.delete')" />
                            </flux:modal.trigger>

                            <flux:modal :name="'delete-subscriber-'.$subscriber->id" class="min-w-[22rem] whitespace-normal">
                                <div class="space-y-6 text-start">
                                    <div>
                                        <flux:heading size="lg">{{ __('admin.newsletter.delete_heading') }}</flux:heading>
                                        <flux:text class="mt-2">{{ __('admin.newsletter.delete_text', ['email' => $subscriber->email]) }}</flux:text>
                                    </div>
                                    <div class="flex gap-2">
                                        <flux:spacer />
                                        <flux:button variant="danger" icon="trash" wire:click="delete({{ $subscriber->id }})">{{ __('common.delete') }}</flux:button>
                                    </div>
                                </div>
                            </flux:modal>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

    <flux:modal name="subscriber-form" class="w-full md:w-[32rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ __('admin.newsletter.create') }}</flux:heading>

            <flux:input wire:model="email" type="email" :label="__('newsletter.email')" :description:trailing="__('admin.newsletter.create_hint')" required />
            <flux:switch wire:model="canUnsubscribe" :label="__('admin.newsletter.can_unsubscribe')" :description="__('admin.newsletter.can_unsubscribe_hint')" />

            <div class="flex gap-2">
                <flux:spacer />
                <flux:button type="submit" variant="primary" icon="save">{{ __('common.save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
