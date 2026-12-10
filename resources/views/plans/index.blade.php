<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Plans')" icon="layers">
            {{ trans_choice(':count plan|:count plans', $plans->total(), ['count' => $plans->total()]) }}

            @can('manage-plans')
                <x-slot name="actions">
                    <button type="button" class="ui-button" x-data x-on:click="$dispatch('open-plan-form')">
                        <x-icon name="plus" class="h-[18px] w-[18px]" />
                        {{ __('Add plan') }}
                    </button>
                </x-slot>
            @endcan
        </x-page-header>
    </x-slot>

    @php
        $filtered = filled($filters['status'] ?? null);
        $deletedView = ($filters['status'] ?? '') === 'deleted';
        $featureLines = collect($plans->items())->mapWithKeys(fn ($plan) => [
            $plan->id => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $plan->features)))),
        ]);
    @endphp

    <div class="mx-auto max-w-7xl space-y-5 px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <form method="GET" action="{{ route('plans.index') }}" class="ui-card flex flex-col gap-4 p-4 sm:flex-row sm:items-end sm:p-5">
            <div class="sm:w-44">
                <label for="status" class="ui-label">{{ __('Status') }}</label>
                <select id="status" name="status" class="ui-select">
                    <option value="" @selected(($filters['status'] ?? '') === '')>{{ __('All') }}</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>{{ __('Active') }}</option>
                    <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>{{ __('Inactive') }}</option>
                    @can('manage-plans')
                        <option value="deleted" @selected($deletedView)>{{ __('Deleted') }}</option>
                    @endcan
                </select>
                <x-input-error class="mt-2" :messages="$errors->get('status')" />
            </div>

            <div class="flex items-center gap-4">
                <button type="submit" class="ui-button-quiet">
                    <x-icon name="filter" class="h-4 w-4" />
                    {{ __('Filter') }}
                </button>

                @if ($filtered)
                    <a href="{{ route('plans.index') }}" class="ui-link">{{ __('Clear') }}</a>
                @endif
            </div>
        </form>

        <div class="ui-card">
            @if ($plans->total() === 0)
                @if ($filtered)
                    <x-empty-state icon="filter" :title="__('No plans match this filter.')" />
                @else
                    <x-empty-state icon="layers" :title="__('No plans yet.')">
                        @can('manage-plans')
                            <button type="button" class="ui-button ui-button-sm" x-data x-on:click="$dispatch('open-plan-form')">
                                <x-icon name="plus" class="h-4 w-4" />
                                {{ __('Add the first plan') }}
                            </button>
                        @endcan
                    </x-empty-state>
                @endif
            @else
                {{-- The rate board: one line per plan, priced on the end side like the list at a front desk. --}}
                <ul role="list" class="divide-y divide-rule/70">
                    @foreach ($plans as $plan)
                        <li @class(['flex flex-col gap-4 px-5 py-5 sm:flex-row sm:items-start sm:justify-between sm:gap-8 sm:px-6', 'bg-paper/50' => ! $plan->is_active])>
                            <div class="flex min-w-0 gap-4">
                                <span @class(['ui-icon-tile hidden h-10 w-10 sm:inline-flex', 'bg-paper! text-pine/50!' => ! $plan->is_active]) aria-hidden="true">
                                    <x-icon :name="$plan->isHourly() ? 'clock' : 'layers'" class="h-5 w-5" />
                                </span>

                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                                        @if ($deletedView)
                                            {{-- A deleted plan has no page to open: show and edit would 404. --}}
                                            <span class="text-lg font-semibold tracking-tight text-pine/60">{{ $plan->name }}</span>

                                            <span class="ui-badge ui-badge-rose">
                                                <x-icon name="trash" class="h-3.5 w-3.5" />
                                                {{ __('Deleted on') }} <span dir="ltr" class="tabular-nums">{{ $plan->deleted_at->format('Y-m-d') }}</span>
                                            </span>
                                        @else
                                            <a href="{{ route('plans.show', $plan) }}" @class([
                                                'rounded-sm text-lg font-semibold tracking-tight hover:underline hover:underline-offset-4 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-pine',
                                                'text-pine' => $plan->is_active,
                                                'text-pine/60' => ! $plan->is_active,
                                            ])>{{ $plan->name }}</a>

                                            <x-status-badge :status="$plan->is_active" />
                                        @endif

                                        @if ($plan->isHourly())
                                            <span class="ui-badge ui-badge-sky">
                                                <x-icon name="clock" class="h-3.5 w-3.5" />
                                                {{ \App\Enums\PlanDurationUnit::Hours->label() }}
                                            </span>
                                        @endif
                                    </div>

                                    <div class="mt-2.5 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-pine/80">
                                        <span class="inline-flex items-center gap-1.5 tabular-nums">
                                            <x-icon :name="$plan->isHourly() ? 'timer' : 'calendar'" class="h-4 w-4 text-pine/50" />
                                            {{ $plan->durationLabel() }}
                                        </span>

                                        <span class="inline-flex items-center gap-2">
                                            <x-icon name="snowflake" class="h-4 w-4 text-pine/50" />
                                            @include('plans.partials.freeze-bar', ['plan' => $plan, 'class' => 'h-1.5 w-20'])
                                            <span class="tabular-nums">
                                                {{ $plan->max_freeze_days === 0 ? __('No freezing') : trans_choice('Freeze up to :count day|Freeze up to :count days', $plan->max_freeze_days, ['count' => $plan->max_freeze_days]) }}
                                            </span>
                                        </span>
                                    </div>

                                    @if (count($featureLines[$plan->id]) > 0)
                                        <p class="mt-2 max-w-prose truncate text-sm text-pine/60">
                                            {{ implode(', ', array_slice($featureLines[$plan->id], 0, 3)).(count($featureLines[$plan->id]) > 3 ? ', …' : '') }}
                                        </p>
                                    @endif
                                </div>
                            </div>

                            <div class="flex shrink-0 items-center justify-between gap-6 sm:flex-col sm:items-end sm:gap-2">
                                <p class="whitespace-nowrap tabular-nums" dir="ltr">
                                    <span @class(['text-2xl font-semibold tracking-tight', 'text-pine' => $plan->is_active, 'text-pine/60' => ! $plan->is_active])>{{ $plan->price }}</span> <span class="text-sm font-medium text-pine/60">{{ config('app.currency') }}</span>
                                </p>

                                @if ($deletedView)
                                    @can('manage-plans')
                                        <form method="POST" action="{{ route('plans.restore', $plan) }}" data-confirm="{{ __('Restore this plan?') }}" data-confirm-button="{{ __('Restore') }}">
                                            @csrf
                                            @method('PATCH')

                                            <button type="submit" class="ui-button-quiet ui-button-sm">
                                                <x-icon name="restore" class="h-4 w-4" />
                                                {{ __('Restore') }}<span class="sr-only"> {{ $plan->name }}</span>
                                            </button>
                                        </form>
                                    @endcan
                                @else
                                    <span class="inline-flex items-center gap-1">
                                        <a href="{{ route('plans.show', $plan) }}" class="ui-icon-button" title="{{ __('View') }}">
                                            <x-icon name="eye" class="h-[18px] w-[18px]" />
                                            <span class="sr-only">{{ __('View') }} {{ $plan->name }}</span>
                                        </a>
                                        @can('manage-plans')
                                            <button type="button" class="ui-icon-button" title="{{ __('Edit') }}" x-data x-on:click="$dispatch('open-plan-form', { id: {{ $plan->id }} })">
                                                <x-icon name="pencil" class="h-[18px] w-[18px]" />
                                                <span class="sr-only">{{ __('Edit') }} {{ $plan->name }}</span>
                                            </button>
                                        @endcan
                                    </span>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>

                @if ($plans->hasPages())
                    <div class="border-t border-rule/70 px-5 py-4 sm:px-6">
                        {{ $plans->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>

    @can('manage-plans')
        <livewire:plan-form />
    @endcan
</x-app-layout>
