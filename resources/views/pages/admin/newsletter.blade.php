<?php

use App\Livewire\Concerns\SortsTable;
use App\Models\NewsletterSubscriber;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Newsletter')] class extends Component {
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
        ], [], ['email' => 'E-Mail-Adresse']);

        NewsletterSubscriber::updateOrCreate(
            ['email' => $this->email],
            ['confirmed_at' => now(), 'can_unsubscribe' => $this->canUnsubscribe],
        );

        Flux::modal('subscriber-form')->close();
        Flux::toast(text: __('Adresse hinzugefügt.'), variant: 'success');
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
        Flux::toast(text: __('Adresse gelöscht.'));
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Newsletter') }}</flux:heading>
            <flux:subheading>{{ __('Jeden Sonntag gehen die Veranstaltungen der nächsten Woche an alle bestätigten Adressen. Für Verteiler lässt sich die Abmeldung abschalten, damit nicht eine Person alle abmeldet.') }}</flux:subheading>
        </div>

        <flux:button wire:click="create" variant="primary" icon="plus">{{ __('Adresse hinzufügen') }}</flux:button>
    </div>

    @unless (config('calendar.newsletter.enabled'))
        <flux:callout icon="info" :heading="__('Der Newsletter ist ausgeschaltet (NEWSLETTER_ENABLED).')" />
    @endunless

    <flux:input wire:model.live.debounce.300ms="search" icon="search" :placeholder="__('Adressen durchsuchen …')" :aria-label="__('Adressen durchsuchen')" clearable />

    <flux:table :paginate="$this->subscribers">
        <flux:table.columns>
            <x-sort-column column="email" :sort-by="$sortBy" :direction="$sortDirection">{{ __('E-Mail-Adresse') }}</x-sort-column>
            <x-sort-column column="confirmed" :sort-by="$sortBy" :direction="$sortDirection">{{ __('Bestätigt') }}</x-sort-column>
            <x-sort-column column="unsubscribe" :sort-by="$sortBy" :direction="$sortDirection">{{ __('Abmeldung möglich') }}</x-sort-column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->subscribers as $subscriber)
                <flux:table.row :key="$subscriber->id">
                    <flux:table.cell>{{ $subscriber->email }}</flux:table.cell>
                    <flux:table.cell>{{ $subscriber->confirmed_at?->format('d.m.Y') ?? __('ausstehend') }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:switch :checked="$subscriber->can_unsubscribe" wire:click="toggleUnsubscribe({{ $subscriber->id }})" :aria-label="__('Abmeldung möglich: :email', ['email' => $subscriber->email])" />
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:modal.trigger :name="'delete-subscriber-'.$subscriber->id">
                            <flux:button size="sm" icon="trash" :aria-label="__('Löschen')" />
                        </flux:modal.trigger>

                        <flux:modal :name="'delete-subscriber-'.$subscriber->id" class="min-w-[22rem] whitespace-normal">
                            <div class="space-y-6 text-start">
                                <div>
                                    <flux:heading size="lg">{{ __('Adresse löschen?') }}</flux:heading>
                                    <flux:text class="mt-2">{{ __(':email bekommt dann keinen Newsletter mehr.', ['email' => $subscriber->email]) }}</flux:text>
                                </div>
                                <div class="flex gap-2">
                                    <flux:spacer />
                                    <flux:button variant="danger" icon="trash" wire:click="delete({{ $subscriber->id }})">{{ __('Löschen') }}</flux:button>
                                </div>
                            </div>
                        </flux:modal>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4" class="py-8 text-center">
                        <flux:text>{{ $search === '' ? __('Noch keine Adressen angemeldet.') : __('Keine Treffer') }}</flux:text>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="subscriber-form" class="w-full md:w-[32rem]">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ __('Adresse hinzufügen') }}</flux:heading>

            <flux:input wire:model="email" type="email" :label="__('E-Mail-Adresse')" :description:trailing="__('Bekommt den Newsletter ohne weitere Bestätigung.')" required />
            <flux:switch wire:model="canUnsubscribe" :label="__('Abmeldung möglich')" :description="__('Nur für Verteiler abschalten, nicht für einzelne Personen.')" />

            <div class="flex gap-2">
                <flux:spacer />
                <flux:button type="submit" variant="primary" icon="save">{{ __('Speichern') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
