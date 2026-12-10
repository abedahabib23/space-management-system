<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Add plan')" icon="layers" :back="route('plans.index')" :back-label="__('Plans')" />
    </x-slot>

    <div class="mx-auto max-w-7xl px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <form method="POST" action="{{ route('plans.store') }}" class="ui-card max-w-2xl space-y-6 p-5 sm:p-8">
            @csrf

            @include('plans.partials.fields', ['plan' => null])

            <div class="flex flex-wrap items-center gap-5 border-t border-rule/70 pt-6">
                <button type="submit" class="ui-button">
                    <x-icon name="plus" class="h-[18px] w-[18px]" />
                    {{ __('Add plan') }}
                </button>
                <a href="{{ route('plans.index') }}" class="ui-link">{{ __('Cancel') }}</a>
            </div>
        </form>
    </div>
</x-app-layout>
