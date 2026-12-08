<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('subscribers.index') }}" class="ui-link">{{ __('Subscribers') }}</a>
        <h1 class="mt-2 text-3xl font-semibold tracking-tight">{{ __('Add subscriber') }}</h1>
    </x-slot>

    <div class="mx-auto max-w-7xl px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <form method="POST" action="{{ route('subscribers.store') }}" class="ui-panel max-w-2xl space-y-6 p-6 sm:p-8">
            @csrf

            @include('subscribers.partials.fields', ['subscriber' => null])

            <div class="flex items-center gap-5 pt-2">
                <button type="submit" class="ui-button">{{ __('Add subscriber') }}</button>
                <a href="{{ route('subscribers.index') }}" class="ui-link">{{ __('Cancel') }}</a>
            </div>
        </form>
    </div>
</x-app-layout>
