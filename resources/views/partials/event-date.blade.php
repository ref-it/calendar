{{-- Datumskachel in der Gruppenfarbe; $event, $large (Terminseite) --}}
@php($large ??= false)
<div @class(['event-ink shrink-0 text-center', 'event-tint w-14 rounded-md py-1.5' => ! $large, 'w-20 rounded-lg bg-white py-2.5 dark:bg-zinc-900/50' => $large]) style="--event-color: {{ $event->group->color }}">
    @if ($large)
        <div class="text-xs">{{ $event->starts_at->isoFormat('dddd') }}</div>
    @endif
    <div @class(['font-semibold tabular-nums', 'text-lg leading-tight' => ! $large, 'text-3xl' => $large])>{{ $event->starts_at->day }}</div>
    <div class="text-xs">{{ $event->starts_at->isoFormat($large ? 'MMM YYYY' : 'MMM') }}</div>
</div>
