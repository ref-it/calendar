{{-- Logo einer Gruppe oder eines Orts, sonst ein Platzhalter; $profile, $size (Tailwind-Klasse) --}}
@if ($profile->logoUrl())
    <img src="{{ $profile->logoUrl() }}" alt="" class="{{ $size }} shrink-0 rounded-lg bg-white object-contain p-1 ring-1 ring-zinc-200 dark:ring-zinc-700" />
@elseif ($profile instanceof \App\Models\Group)
    <div class="{{ $size }} flex shrink-0 items-center justify-center rounded-lg text-lg font-semibold text-white" style="background-color: {{ $profile->color }}" aria-hidden="true">
        {{ mb_strtoupper(mb_substr($profile->name, 0, 1)) }}
    </div>
@else
    <div class="{{ $size }} flex shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-zinc-400 dark:bg-zinc-700 dark:text-zinc-300" aria-hidden="true">
        <flux:icon.map-pin />
    </div>
@endif
