<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Subscribers')" icon="users">
            {{ trans_choice(':count subscriber|:count subscribers', $subscribers->total(), ['count' => $subscribers->total()]) }}

            <x-slot name="actions">
                <button type="button" class="ui-button" x-data x-on:click="$dispatch('open-subscriber-form')">
                    <x-icon name="user-plus" class="h-[18px] w-[18px]" />
                    {{ __('Add subscriber') }}
                </button>
            </x-slot>
        </x-page-header>
    </x-slot>

    @php
        $filtered = filled($filters['search'] ?? null) || filled($filters['status'] ?? null);
        $deletedView = ($filters['status'] ?? '') === 'deleted';
    @endphp

    <div class="mx-auto max-w-7xl space-y-5 px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <form method="GET" action="{{ route('subscribers.index') }}" role="search" class="ui-card flex flex-col gap-4 p-4 sm:flex-row sm:items-end sm:p-5">
            <div class="sm:flex-1">
                <label for="search" class="ui-label">{{ __('Search by name or phone') }}</label>
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute start-3 top-1/2 mt-[3px] h-[18px] w-[18px] -translate-y-1/2 text-pine/40" />
                    <input id="search" name="search" type="search" class="ui-input ps-10" value="{{ $filters['search'] ?? '' }}" maxlength="100" autocomplete="off">
                </div>
                <x-input-error class="mt-2" :messages="$errors->get('search')" />
            </div>

            <div class="sm:w-44">
                <label for="status" class="ui-label">{{ __('Status') }}</label>
                <select id="status" name="status" class="ui-select">
                    <option value="" @selected(($filters['status'] ?? '') === '')>{{ __('All') }}</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>{{ __('Active') }}</option>
                    <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>{{ __('Inactive') }}</option>
                    @can('toggle-subscriber')
                        <option value="deleted" @selected($deletedView)>{{ __('Deleted') }}</option>
                    @endcan
                </select>
                <x-input-error class="mt-2" :messages="$errors->get('status')" />
            </div>

            <div class="flex items-center gap-4">
                <button type="submit" class="ui-button-quiet">
                    <x-icon name="filter" class="h-4 w-4" />
                    {{ __('Search') }}
                </button>

                @if ($filtered)
                    <a href="{{ route('subscribers.index') }}" class="ui-link">{{ __('Clear') }}</a>
                @endif
            </div>
        </form>

        <div class="ui-card">
            @if ($subscribers->total() === 0)
                @if ($filtered)
                    <x-empty-state icon="search" :title="__('No subscribers match this search.')" :text="__('Check the spelling, or search by phone number instead.')" />
                @else
                    <x-empty-state icon="users" :title="__('No subscribers yet.')">
                        <button type="button" class="ui-button ui-button-sm" x-data x-on:click="$dispatch('open-subscriber-form')">
                            <x-icon name="user-plus" class="h-4 w-4" />
                            {{ __('Add the first subscriber') }}
                        </button>
                    </x-empty-state>
                @endif
            @else
                {{-- relative: keeps the absolutely positioned sr-only labels inside the scroll area on small screens. --}}
                <div class="relative overflow-x-auto">
                    <table class="ui-table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('Name') }}</th>
                                <th scope="col">{{ __('Phone') }}</th>
                                <th scope="col">{{ __('Email') }}</th>
                                <th scope="col">{{ __('Status') }}</th>
                                <th scope="col" class="text-end!"><span class="sr-only">{{ __('Actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($subscribers as $subscriber)
                                <tr>
                                    <td class="whitespace-nowrap">
                                        <span class="flex items-center gap-3">
                                            <span aria-hidden="true" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-paper text-sm font-semibold text-pine/70">{{ mb_substr(trim($subscriber->full_name), 0, 1) }}</span>
                                            @if ($deletedView)
                                                {{-- A deleted subscriber has no page to open: show and edit would 404. --}}
                                                <span class="font-semibold text-pine/60">{{ $subscriber->full_name }}</span>
                                            @else
                                                <a href="{{ route('subscribers.show', $subscriber) }}" class="rounded-sm font-semibold text-pine hover:underline hover:underline-offset-4 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-pine">{{ $subscriber->full_name }}</a>
                                            @endif
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap tabular-nums text-pine/80"><span dir="ltr">{{ $subscriber->phone }}</span></td>
                                    <td class="whitespace-nowrap text-pine/80">{{ $subscriber->email ?? '—' }}</td>
                                    <td class="whitespace-nowrap">
                                        @if ($deletedView)
                                            <span class="ui-badge ui-badge-rose">
                                                <x-icon name="trash" class="h-3.5 w-3.5" />
                                                {{ __('Deleted on') }} <span dir="ltr" class="tabular-nums">{{ $subscriber->deleted_at->format('Y-m-d') }}</span>
                                            </span>
                                        @else
                                            <x-status-badge :status="$subscriber->is_active" />
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap text-end">
                                        @if ($deletedView)
                                            @can('toggle-subscriber')
                                                <form method="POST" action="{{ route('subscribers.restore', $subscriber) }}" data-confirm="{{ __('Restore this subscriber?') }}" data-confirm-button="{{ __('Restore') }}">
                                                    @csrf
                                                    @method('PATCH')

                                                    <button type="submit" class="ui-button-quiet ui-button-sm">
                                                        <x-icon name="restore" class="h-4 w-4" />
                                                        {{ __('Restore') }}<span class="sr-only"> {{ $subscriber->full_name }}</span>
                                                    </button>
                                                </form>
                                            @endcan
                                        @else
                                            <span class="inline-flex items-center gap-1">
                                                <a href="{{ route('subscribers.show', $subscriber) }}" class="ui-icon-button" title="{{ __('View') }}">
                                                    <x-icon name="eye" class="h-[18px] w-[18px]" />
                                                    <span class="sr-only">{{ __('View') }} {{ $subscriber->full_name }}</span>
                                                </a>
                                                <button type="button" class="ui-icon-button" title="{{ __('Edit') }}" x-data x-on:click="$dispatch('open-subscriber-form', { id: {{ $subscriber->id }} })">
                                                    <x-icon name="pencil" class="h-[18px] w-[18px]" />
                                                    <span class="sr-only">{{ __('Edit') }} {{ $subscriber->full_name }}</span>
                                                </button>
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($subscribers->hasPages())
                    <div class="border-t border-rule/70 px-5 py-4 sm:px-6">
                        {{ $subscribers->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
    <livewire:subscriber-form />
</x-app-layout>
