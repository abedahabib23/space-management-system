<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Add subscriber')" icon="user-plus" :back="route('subscribers.index')" :back-label="__('Subscribers')" />
    </x-slot>

    <div class="mx-auto max-w-7xl px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <form method="POST" action="{{ route('subscribers.store') }}" class="ui-card max-w-2xl space-y-6 p-5 sm:p-8">
            @csrf

            @include('subscribers.partials.fields', ['subscriber' => null])

            <div class="flex flex-wrap items-center gap-5 border-t border-rule/70 pt-6">
                <button type="submit" class="ui-button">
                    <x-icon name="user-plus" class="h-[18px] w-[18px]" />
                    {{ __('Add subscriber') }}
                </button>
                <a href="{{ route('subscribers.index') }}" class="ui-link">{{ __('Cancel') }}</a>
            </div>
        </form>
    </div>
</x-app-layout>
