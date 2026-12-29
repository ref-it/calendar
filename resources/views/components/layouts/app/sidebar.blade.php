@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        @php($scripts = ['resources/js/map.js'])
        @include('partials.head')
    </head>
    <body class="flex h-full w-full overflow-hidden bg-zinc-50 dark:bg-zinc-900">
        @include('partials.admin.sidebar')

        <div class="grid h-full w-full min-w-0 grid-rows-[auto_1fr]">
            @include('partials.admin.header', ['title' => $title])

            <main class="h-full flex-1 overflow-x-hidden overflow-y-auto">
                <div class="w-full p-6 lg:p-8">
                    {{ $slot }}
                </div>
            </main>
        </div>

        @persist('toast')
            @foreach (['top end' => 'sm:hidden', 'bottom start' => 'max-sm:hidden'] as $position => $visibility)
                <div class="{{ $visibility }}">
                    <flux:toast.group :position="$position">
                        <flux:toast />
                    </flux:toast.group>
                </div>
            @endforeach
        @endpersist


        @fluxScripts(['nonce' => Vite::cspNonce()])
    </body>
</html>
