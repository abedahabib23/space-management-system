<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="$plan->name" icon="layers" :back="route('plans.index')" :back-label="__('Plans')">
            <span class="flex flex-wrap items-center gap-2 pt-0.5">
                <x-status-badge :status="$plan->is_active" />

                @if ($plan->isHourly())
                    <span class="ui-badge ui-badge-sky">
                        <x-icon name="clock" class="h-3.5 w-3.5" />
                        {{ \App\Enums\PlanDurationUnit::Hours->label() }}
                    </span>
                @endif
            </span>

            @can('manage-plans')
                <x-slot name="actions">
                    <button type="button" class="ui-button-quiet" x-data x-on:click="$dispatch('open-plan-form', { id: {{ $plan->id }} })">
                        <x-icon name="pencil" class="h-[18px] w-[18px]" />
                        {{ __('Edit') }}
                    </button>

                    @if ($plan->is_active)
                        <form method="POST" action="{{ route('plans.deactivate', $plan) }}" data-confirm="{{ __('Deactivate this plan?') }}" data-confirm-button="{{ __('Deactivate') }}" data-confirm-tone="danger">
                            @csrf
                            @method('PATCH')

                            <button type="submit" class="ui-button-danger">
                                <x-icon name="power" class="h-[18px] w-[18px]" />
                                {{ __('Deactivate') }}
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('plans.activate', $plan) }}" data-confirm="{{ __('Activate this plan?') }}" data-confirm-button="{{ __('Activate') }}">
                            @csrf
                            @method('PATCH')

                            <button type="submit" class="ui-button">
                                <x-icon name="power" class="h-[18px] w-[18px]" />
                                {{ __('Activate') }}
                            </button>
                        </form>
                    @endif

                    <form method="POST" action="{{ route('plans.destroy', $plan) }}" data-confirm="{{ __('Delete this plan? It can\'t be chosen for new subscriptions; existing subscriptions keep their terms. An Admin can restore it.') }}" data-confirm-button="{{ __('Delete') }}" data-confirm-tone="danger">
                        @csrf
                        @method('DELETE')

                        <button type="submit" class="ui-button-danger">
                            <x-icon name="trash" class="h-[18px] w-[18px]" />
                            {{ __('Delete') }}
                        </button>
                    </form>
                </x-slot>
            @endcan
        </x-page-header>
    </x-slot>

    @php
        $featureLines = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $plan->features))));
    @endphp

    <div class="mx-auto max-w-7xl space-y-5 px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        {{-- Terms: what the front desk quotes. --}}
        <x-card :title="__('Terms')" icon="receipt" id="terms-heading">
            <dl class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3 lg:gap-10">
                <div>
                    <dt class="ui-meta-label">
                        <x-icon name="banknote" class="h-4 w-4" />
                        {{ __('Price') }}
                    </dt>
                    <dd class="mt-1.5">
                        <p class="whitespace-nowrap tabular-nums text-pine">
                            <span dir="ltr"><span class="text-3xl font-semibold tracking-tight">{{ $plan->price }}</span> <span class="text-base font-medium text-pine/60">{{ config('app.currency') }}</span></span>
                        </p>
                        <p class="mt-1 text-sm text-pine/65">
                            @if ($plan->isHourly())
                                {{ trans_choice('for :count hour|for :count hours', $plan->duration_hours, ['count' => $plan->duration_hours]) }}
                            @else
                                {{ trans_choice('for :count day|for :count days', $plan->duration_days, ['count' => $plan->duration_days]) }}
                            @endif
                        </p>
                    </dd>
                </div>

                <div>
                    <dt class="ui-meta-label">
                        <x-icon :name="$plan->isHourly() ? 'timer' : 'calendar'" class="h-4 w-4" />
                        {{ __('Duration') }}
                    </dt>
                    <dd class="mt-1.5 text-lg font-semibold tabular-nums text-pine">{{ $plan->durationLabel() }}</dd>
                </div>

                <div class="sm:col-span-2 lg:col-span-1">
                    <dt class="ui-meta-label">
                        <x-icon name="snowflake" class="h-4 w-4" />
                        {{ __('Max freeze days') }}
                    </dt>
                    <dd class="mt-1.5">
                        <p class="text-[15px] font-medium text-pine">
                            @if ($plan->max_freeze_days === 0)
                                {{ __('No freezing') }}
                            @else
                                {{ trans_choice('Up to :count day can be frozen|Up to :count days can be frozen', $plan->max_freeze_days, ['count' => $plan->max_freeze_days]) }}
                            @endif
                        </p>

                        @include('plans.partials.freeze-bar', ['plan' => $plan, 'class' => 'mt-3 h-2 w-full max-w-xs'])
                    </dd>
                </div>
            </dl>
        </x-card>

        <x-card :title="__('Features')" icon="sparkles" id="features-heading">
            @if (count($featureLines) === 0)
                <p class="text-[15px] text-pine/65">{{ __('No features listed.') }}</p>
            @else
                <ul role="list" class="grid gap-x-10 gap-y-3 text-[15px] text-pine sm:grid-cols-2">
                    @foreach ($featureLines as $line)
                        <li class="flex items-start gap-3">
                            <x-icon name="check" class="mt-0.5 h-[18px] w-[18px] shrink-0 text-pine/50" />
                            <span>{{ $line }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    </div>

    @can('manage-plans')
        <livewire:plan-form />
    @endcan
</x-app-layout>
