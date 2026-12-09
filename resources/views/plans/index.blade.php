<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl font-semibold tracking-tight">{{ __('Plans') }}</h1>
                <p class="mt-1 text-[15px] text-pine/70">
                    {{ trans_choice(':count plan|:count plans', $plans->total(), ['count' => $plans->total()]) }}
                </p>
            </div>

            @can('manage-plans')
                <a href="{{ route('plans.create') }}" class="ui-button">{{ __('Add plan') }}</a>
            @endcan
        </div>
    </x-slot>

    @php($filtered = filled($filters['status'] ?? null))

    <div class="mx-auto max-w-7xl space-y-6 px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <form method="GET" action="{{ route('plans.index') }}" class="flex flex-col gap-4 sm:flex-row sm:items-end">
            <div class="sm:w-44">
                <label for="status" class="ui-label">{{ __('Status') }}</label>
                <select id="status" name="status" class="ui-select">
                    <option value="" @selected(($filters['status'] ?? '') === '')>{{ __('All') }}</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>{{ __('Active') }}</option>
                    <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>{{ __('Inactive') }}</option>
                </select>
                <x-input-error class="mt-2 text-red-700!" :messages="$errors->get('status')" />
            </div>

            <div class="flex items-center gap-5">
                <button type="submit" class="ui-button-quiet">{{ __('Filter') }}</button>

                @if ($filtered)
                    <a href="{{ route('plans.index') }}" class="ui-link">{{ __('Clear') }}</a>
                @endif
            </div>
        </form>

        <div class="ui-panel">
            @if ($plans->total() === 0)
                <div class="px-6 py-12">
                    @if ($filtered)
                        <p class="text-[15px] text-pine">{{ __('No plans match this filter.') }}</p>
                    @else
                        <p class="text-[15px] text-pine">{{ __('No plans yet.') }}</p>
                        @can('manage-plans')
                            <a href="{{ route('plans.create') }}" class="ui-link mt-2 inline-block">{{ __('Add the first plan') }}</a>
                        @endcan
                    @endif
                </div>
            @else
                {{-- The rate board: one line per plan, priced on the right like the list at a front desk. --}}
                <ul role="list" class="divide-y divide-rule">
                    @foreach ($plans as $plan)
                        @php($featureLines = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $plan->features)))))

                        <li @class(['flex flex-col gap-4 px-6 py-5 sm:flex-row sm:items-start sm:justify-between sm:gap-8', 'bg-paper/60' => ! $plan->is_active])>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <a href="{{ route('plans.show', $plan) }}" @class([
                                        'rounded-sm text-lg font-semibold tracking-tight hover:underline hover:underline-offset-4 focus:outline-none focus-visible:ring-2 focus-visible:ring-pine',
                                        'text-pine' => $plan->is_active,
                                        'text-pine/60' => ! $plan->is_active,
                                    ])>{{ $plan->name }}</a>

                                    <span class="inline-flex items-center gap-2 text-sm text-pine/70">
                                        <span @class(['ui-desk', 'ui-desk-on' => $plan->is_active]) aria-hidden="true"></span>
                                        {{ $plan->is_active ? __('Active') : __('Inactive') }}
                                    </span>
                                </div>

                                <div class="mt-2 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-pine/80">
                                    <span class="tabular-nums">{{ trans_choice(':count day|:count days', $plan->duration_days, ['count' => $plan->duration_days]) }}</span>

                                    @if ($plan->isHourBundle())
                                        <span class="tabular-nums">{{ trans_choice(':count hour included|:count hours included', $plan->included_hours, ['count' => $plan->included_hours]) }}</span>
                                    @endif

                                    <span class="inline-flex items-center gap-2.5">
                                        @include('plans.partials.freeze-bar', ['plan' => $plan, 'class' => 'h-1.5 w-24'])
                                        <span class="tabular-nums">
                                            {{ $plan->max_freeze_days === 0 ? __('No freezing') : trans_choice('Freeze up to :count day|Freeze up to :count days', $plan->max_freeze_days, ['count' => $plan->max_freeze_days]) }}
                                        </span>
                                    </span>
                                </div>

                                @if (count($featureLines) > 0)
                                    <p class="mt-2 max-w-prose truncate text-sm text-pine/60">
                                        {{ implode(', ', array_slice($featureLines, 0, 3)).(count($featureLines) > 3 ? ', …' : '') }}
                                    </p>
                                @endif
                            </div>

                            <div class="flex shrink-0 items-center justify-between gap-6 sm:flex-col sm:items-end sm:gap-2">
                                <p class="whitespace-nowrap tabular-nums" dir="ltr">
                                    <span @class(['text-2xl font-semibold tracking-tight', 'text-pine/60' => ! $plan->is_active])>{{ $plan->price }}</span> <span class="text-sm font-medium text-pine/60">{{ config('app.currency') }}</span>
                                </p>

                                @can('manage-plans')
                                    <a href="{{ route('plans.edit', $plan) }}" class="ui-link">
                                        {{ __('Edit') }}<span class="sr-only"> {{ $plan->name }}</span>
                                    </a>
                                @endcan
                            </div>
                        </li>
                    @endforeach
                </ul>

                @if ($plans->hasPages())
                    <div class="border-t border-rule px-6 py-4">
                        {{ $plans->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
</x-app-layout>
