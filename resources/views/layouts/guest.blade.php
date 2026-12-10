<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($heading) ? strip_tags($heading).' · ' : '' }}{{ __(config('app.name', 'Laravel')) }}</title>

        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

        <!-- Fonts -->
        @fonts

        <!-- Scripts -->
        @livewireStyles
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-paper font-sans text-pine antialiased">
        <div class="min-h-screen lg:grid lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
            {{-- Floor plan panel (decorative, wide screens only) --}}
            <aside class="relative hidden overflow-hidden bg-pine lg:flex lg:flex-col lg:justify-between lg:p-12" aria-hidden="true">
                <p class="inline-flex items-center gap-3 text-lg font-semibold tracking-tight text-white"><x-application-logo class="h-9 w-9 text-sage" />{{ __(config('app.name', 'Laravel')) }}</p>

                @php
                    $deskCols = [50, 82, 140, 172, 230, 262];
                    $deskRows = [190, 210, 260, 280, 330, 350, 400, 420];
                    // [col, row] of the desks drawn as taken, in the order they fill in.
                    $taken = [[0, 0], [3, 1], [1, 2], [4, 2], [0, 4], [5, 3], [2, 5], [3, 6], [1, 7], [5, 6], [4, 0]];
                @endphp

                <svg viewBox="0 0 420 520" class="mx-auto my-10 w-full max-w-md" fill="none" stroke="currentColor" stroke-linecap="square">
                    <g class="text-sage" stroke-width="3">
                        {{-- Outer walls, with the entrance gap at the bottom --}}
                        <path d="M150 500 H20 V20 H400 V500 H200" />
                        {{-- Meeting room --}}
                        <path d="M20 150 H110 M150 150 H190 V20" />
                        {{-- Phone booths --}}
                        <path d="M320 20 V170 M320 70 H400 M320 120 H400 M320 170 H400" />
                        {{-- Kitchen --}}
                        <path d="M320 400 H400 M320 400 V430" />
                    </g>

                    <g class="text-sage" stroke-width="1.5">
                        {{-- Door swings --}}
                        <path d="M200 500 A50 50 0 0 0 150 450 V500" />
                        <path d="M110 150 A40 40 0 0 1 150 110" stroke-dasharray="3 4" />
                        {{-- Meeting table and chairs --}}
                        <ellipse cx="100" cy="82" rx="44" ry="22" />
                        @foreach ([[70, 48], [100, 44], [130, 48], [70, 116], [100, 120], [130, 116]] as [$cx, $cy])
                            <circle cx="{{ $cx }}" cy="{{ $cy }}" r="6" />
                        @endforeach
                        {{-- Kitchen counter --}}
                        <rect x="360" y="440" width="34" height="54" rx="2" />

                        {{-- Open desks --}}
                        @foreach ($deskRows as $y)
                            @foreach ($deskCols as $x)
                                <rect x="{{ $x }}" y="{{ $y }}" width="30" height="18" rx="2" />
                            @endforeach
                        @endforeach
                    </g>

                    <g class="text-tape" fill="currentColor" stroke="none">
                        @foreach ($taken as $i => [$col, $row])
                            <rect class="plan-desk-on" style="--i: {{ $i }}" x="{{ $deskCols[$col] }}" y="{{ $deskRows[$row] }}" width="30" height="18" rx="2" />
                        @endforeach
                    </g>
                </svg>

                <span></span>
            </aside>

            {{-- Form column --}}
            <main class="relative flex min-h-screen flex-col px-6 py-10 sm:px-12 lg:min-h-0 lg:justify-center lg:px-20">
                <div class="flex items-center justify-between gap-4 lg:absolute lg:end-20 lg:top-10">
                    <p class="inline-flex items-center gap-2.5 text-lg font-semibold tracking-tight lg:hidden"><x-application-logo class="h-8 w-8 text-pine-soft" />{{ __(config('app.name', 'Laravel')) }}</p>
                    <div class="ms-auto inline-flex items-center gap-1.5 rounded-full border border-rule/80 bg-white px-3 py-1.5 text-pine/70">
                        <x-icon name="languages" class="h-4 w-4" />
                        <x-locale-switch class="text-pine hover:text-pine-soft focus-visible:ring-pine" />
                    </div>
                </div>

                <div class="mt-16 w-full max-w-sm lg:mt-0">
                    <span aria-hidden="true" class="mb-6 block h-1 w-10 rounded-full bg-citrus"></span>

                    @isset($heading)
                        <h1 class="text-3xl font-semibold tracking-tight text-pine sm:text-4xl">{{ $heading }}</h1>
                    @endisset

                    @isset($intro)
                        <p class="mt-3 text-[15px] leading-relaxed text-pine/70">{{ $intro }}</p>
                    @endisset

                    <div class="mt-8">
                        {{ $slot }}
                    </div>
                </div>
            </main>
        </div>
        @livewireScriptConfig
    </body>
</html>
