<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('plans.index') }}" class="ui-link">{{ __('Plans') }}</a>
        <h1 class="mt-2 text-3xl font-semibold tracking-tight">{{ __('Add plan') }}</h1>
    </x-slot>

    <div class="mx-auto max-w-7xl px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <form method="POST" action="{{ route('plans.store') }}" class="ui-panel max-w-2xl space-y-6 p-6 sm:p-8">
            @csrf

            @include('plans.partials.fields', ['plan' => null])

            <div class="flex items-center gap-5 pt-2">
                <button type="submit" class="ui-button">{{ __('Add plan') }}</button>
                <a href="{{ route('plans.index') }}" class="ui-link">{{ __('Cancel') }}</a>
            </div>
        </form>
    </div>
</x-app-layout>
