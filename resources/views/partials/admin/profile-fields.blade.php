{{-- Felder für die öffentliche Seite (Logo, Social Media); Komponente mit App\Livewire\Concerns\EditsProfile --}}
<div class="flex items-start gap-4">
    <div class="flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 ring-1 ring-zinc-200 dark:bg-zinc-700 dark:ring-zinc-600">
        @if ($logo && $logo->isPreviewable())
            <img src="{{ $logo->temporaryUrl() }}" alt="" class="size-full bg-white object-contain p-1" />
        @elseif ($currentLogo && ! $removeLogo)
            <img src="{{ $currentLogo }}" alt="" class="size-full bg-white object-contain p-1" />
        @else
            <flux:icon.image class="text-zinc-400" />
        @endif
    </div>
    <div class="min-w-0 flex-1 space-y-3">
        <flux:input type="file" wire:model="logo" :label="__('Logo')" accept="image/png,image/jpeg,image/webp,image/gif"
            :description:trailing="__('PNG, JPG, WebP oder GIF, höchstens 2 MB.')" />
        @if ($currentLogo && ! $logo)
            <flux:checkbox wire:model.live="removeLogo" :label="__('Logo entfernen')" />
        @endif
    </div>
</div>

<div class="space-y-3">
    <div>
        <flux:heading size="sm">{{ __('Social Media') }}</flux:heading>
        <flux:text size="sm">{{ __('Adresse des Profils oder nur der Name; bei Mastodon, Pixelfed und PeerTube auch das Handle (@name@instanz). Nur ausgefüllte Felder erscheinen auf der Seite.') }}</flux:text>
    </div>
    <div class="grid items-start gap-x-4 gap-y-6 sm:grid-cols-2">
        @foreach (\App\Support\SocialPlatform::cases() as $platform)
            <flux:field>
                <flux:label class="flex items-center gap-2">
                    <flux:icon :name="$platform->icon()" variant="micro" class="text-zinc-500 dark:text-zinc-400" />
                    {{ $platform->label() }}
                </flux:label>
                <flux:input wire:model="social_links.{{ $platform->value }}" :placeholder="$platform->placeholder()" />
                <flux:error name="social_links.{{ $platform->value }}" />
            </flux:field>
        @endforeach
    </div>
</div>
