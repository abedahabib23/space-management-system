<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Edit plan')" icon="layers" :back="route('plans.show', $plan)" :back-label="$plan->name" />
    </x-slot>

    <div class="mx-auto max-w-7xl px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <form method="POST" action="{{ route('plans.update', $plan) }}" class="ui-card max-w-2xl space-y-6 p-5 sm:p-8">
            @csrf
            @method('PUT')

            @include('plans.partials.fields', ['plan' => $plan, 'unitLocked' => $unitLocked])

            <div class="flex flex-wrap items-center gap-5 border-t border-rule/70 pt-6">
                <button type="submit" class="ui-button">
                    <x-icon name="save" class="h-[18px] w-[18px]" />
                    {{ __('Save changes') }}
                </button>
                <a href="{{ route('plans.show', $plan) }}" class="ui-link">{{ __('Cancel') }}</a>
            </div>
        </form>
    </div>
</x-app-layout>
