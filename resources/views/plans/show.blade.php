<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('plans.index') }}" class="ui-link">{{ __('Plans') }}</a>

        <div class="mt-2 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl font-semibold tracking-tight">{{ $plan->name }}</h1>
                <p class="mt-2 inline-flex items-center gap-2 text-[15px] text-pine/80">
                    <span @class(['ui-desk', 'ui-desk-on' => $plan->is_active]) aria-hidden="true"></span>
                    {{ $plan->is_active ? __('Active') : __('Inactive') }}
                </p>
            </div>

            @can('manage-plans')
                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ route('plans.edit', $plan) }}" class="ui-button-quiet">{{ __('Edit') }}</a>

                    @if ($plan->is_active)
                        <form method="POST" action="{{ route('plans.deactivate', $plan) }}" onsubmit="return confirm(@js(__('Deactivate this plan?')))">
                            @csrf
                            @method('PATCH')

                            <button type="submit" class="ui-button-danger">{{ __('Deactivate') }}</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('plans.activate', $plan) }}" onsubmit="return confirm(@js(__('Activate this plan?')))">
                            @csrf
                            @method('PATCH')

                            <button type="submit" class="ui-button">{{ __('Activate') }}</button>
                        </form>
                    @endif
                </div>
            @endcan
        </div>
    </x-slot>

    @php($featureLines = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $plan->features)))))

    <div class="mx-auto max-w-7xl space-y-6 px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        {{-- Terms: what the front desk quotes. --}}
        <section aria-labelledby="terms-heading" class="ui-panel grid gap-8 p-6 sm:p-8 md:grid-cols-[auto_minmax(0,1fr)] md:gap-14">
            <h2 id="terms-heading" class="sr-only">{{ __('Terms') }}</h2>

            <div>
                <p class="text-sm text-pine/60">{{ __('Price') }}</p>
                <p class="mt-1 whitespace-nowrap tabular-nums">
                    <span dir="ltr"><span class="text-4xl font-semibold tracking-tight">{{ $plan->price }}</span> <span class="text-base font-medium text-pine/60">{{ config('app.currency') }}</span></span>
                </p>
                <p class="mt-1 text-[15px] text-pine/70">
                    {{ trans_choice('for :count day|for :count days', $plan->duration_days, ['count' => $plan->duration_days]) }}
                </p>
            </div>

            <div class="md:self-end">
                <div class="flex items-baseline justify-between gap-4 text-sm">
                    <p class="text-pine/60">{{ __('Duration') }}</p>
                    <p class="font-medium tabular-nums">{{ trans_choice(':count day|:count days', $plan->duration_days, ['count' => $plan->duration_days]) }}</p>
                </div>

                <div class="mt-2 flex items-baseline justify-between gap-4 text-sm">
                    <p class="text-pine/60">{{ __('Hours') }}</p>
                    <p class="font-medium tabular-nums">{{ $plan->isHourBundle() ? trans_choice(':count hour included|:count hours included', $plan->included_hours, ['count' => $plan->included_hours]) : __('Unlimited during the duration') }}</p>
                </div>

                @include('plans.partials.freeze-bar', ['plan' => $plan, 'class' => 'mt-3 h-2.5 w-full'])

                <p class="mt-3 inline-flex items-center gap-2 text-[15px]">
                    <span @class(['inline-block h-2.5 w-4 rounded-[2px]', 'bg-tape' => $plan->max_freeze_days > 0, 'border border-sage' => $plan->max_freeze_days === 0]) aria-hidden="true"></span>
                    @if ($plan->max_freeze_days === 0)
                        {{ __('No freezing') }}
                    @else
                        {{ trans_choice('Up to :count day can be frozen|Up to :count days can be frozen', $plan->max_freeze_days, ['count' => $plan->max_freeze_days]) }}
                    @endif
                </p>
            </div>
        </section>

        <section aria-labelledby="features-heading" class="ui-panel p-6 sm:p-8">
            <h2 id="features-heading" class="text-lg font-semibold">{{ __('Features') }}</h2>

            @if (count($featureLines) === 0)
                <p class="mt-2 text-[15px] text-pine/70">{{ __('No features listed.') }}</p>
            @else
                <ul role="list" class="mt-4 grid gap-x-10 gap-y-3 text-[15px] sm:grid-cols-2">
                    @foreach ($featureLines as $line)
                        <li class="flex items-baseline gap-3">
                            <span class="ui-desk translate-y-[-1px]" aria-hidden="true"></span>
                            <span>{{ $line }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-app-layout>
