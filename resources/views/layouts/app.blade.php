<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ __(config('app.name', 'Laravel')) }}</title>

        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

        <!-- Fonts -->
        @fonts

        {{-- Labels the dialogs and toasts in resources/js/ui.js use, in the page's language. --}}
        <script>
            window.BayyaraUi = { text: @json(['confirm' => __('Confirm'), 'cancel' => __('Go back')]) };
        </script>

        <!-- Scripts -->
        @livewireStyles
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-paper font-sans text-pine antialiased">
        <div class="min-h-screen">
            @include('layouts.navigation')

            <!-- Page Heading -->
            @isset($header)
                <header class="mx-auto max-w-7xl px-4 pb-2 pt-10 sm:px-6 lg:px-8">
                    {{ $header }}
                </header>
            @endisset

            <!-- Page Content -->
            <main>
                {{-- Flash messages become toasts (resources/js/ui.js). The text stays in the page, hidden. --}}
                @if (session('success'))
                    <div data-toast="success" role="status" hidden>{{ __(session('success')) }}</div>
                @endif
                @if ($errors->any())
                    <div data-toast="error" hidden>{{ __('Some details need your attention.') }}</div>
                @endif

                {{ $slot }}
            </main>
        </div>
        @livewireScriptConfig
    </body>
</html>
