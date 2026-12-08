<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl font-semibold tracking-tight">{{ __('Subscribers') }}</h1>
                <p class="mt-1 text-[15px] text-pine/70">
                    {{ trans_choice(':count subscriber|:count subscribers', $subscribers->total(), ['count' => $subscribers->total()]) }}
                </p>
            </div>

            <a href="{{ route('subscribers.create') }}" class="ui-button">{{ __('Add subscriber') }}</a>
        </div>
    </x-slot>

    @php($filtered = filled($filters['search'] ?? null) || filled($filters['status'] ?? null))

    <div class="mx-auto max-w-7xl space-y-6 px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <form method="GET" action="{{ route('subscribers.index') }}" role="search" class="flex flex-col gap-4 sm:flex-row sm:items-end">
            <div class="sm:flex-1">
                <label for="search" class="ui-label">{{ __('Search by name or phone') }}</label>
                <input id="search" name="search" type="search" class="ui-input" value="{{ $filters['search'] ?? '' }}" maxlength="100" autocomplete="off">
                <x-input-error class="mt-2 text-red-700!" :messages="$errors->get('search')" />
            </div>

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
                <button type="submit" class="ui-button-quiet">{{ __('Search') }}</button>

                @if ($filtered)
                    <a href="{{ route('subscribers.index') }}" class="ui-link">{{ __('Clear') }}</a>
                @endif
            </div>
        </form>

        <div class="ui-panel overflow-hidden">
            @if ($subscribers->total() === 0)
                <div class="px-6 py-12">
                    @if ($filtered)
                        <p class="text-[15px] text-pine">{{ __('No subscribers match this search.') }}</p>
                        <p class="mt-1 text-sm text-pine/70">{{ __('Check the spelling, or search by phone number instead.') }}</p>
                    @else
                        <p class="text-[15px] text-pine">{{ __('No subscribers yet.') }}</p>
                        <a href="{{ route('subscribers.create') }}" class="ui-link mt-2 inline-block">{{ __('Add the first subscriber') }}</a>
                    @endif
                </div>
            @else
                {{-- relative: keeps the absolutely positioned sr-only labels inside the scroll area on small screens. --}}
                <div class="relative overflow-x-auto">
                    <table class="min-w-full text-[15px]">
                        <thead>
                            <tr class="text-start text-sm text-pine/60">
                                <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Name') }}</th>
                                <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Phone') }}</th>
                                <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Email') }}</th>
                                <th scope="col" class="px-6 py-3 text-start font-medium">{{ __('Status') }}</th>
                                <th scope="col" class="px-6 py-3 text-end font-medium"><span class="sr-only">{{ __('Actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($subscribers as $subscriber)
                                <tr class="border-t border-rule">
                                    <td class="whitespace-nowrap px-6 py-3.5">
                                        <a href="{{ route('subscribers.show', $subscriber) }}" class="rounded-sm font-semibold text-pine hover:underline hover:underline-offset-4 focus:outline-none focus-visible:ring-2 focus-visible:ring-pine">{{ $subscriber->full_name }}</a>
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3.5 tabular-nums text-pine/80"><span dir="ltr">{{ $subscriber->phone }}</span></td>
                                    <td class="whitespace-nowrap px-6 py-3.5 text-pine/80">{{ $subscriber->email ?? '—' }}</td>
                                    <td class="whitespace-nowrap px-6 py-3.5">
                                        <span class="inline-flex items-center gap-2 text-sm">
                                            <span @class(['ui-desk', 'ui-desk-on' => $subscriber->is_active]) aria-hidden="true"></span>
                                            {{ $subscriber->is_active ? __('Active') : __('Inactive') }}
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-3.5 text-end">
                                        <a href="{{ route('subscribers.edit', $subscriber) }}" class="ui-link">
                                            {{ __('Edit') }}<span class="sr-only"> {{ $subscriber->full_name }}</span>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($subscribers->hasPages())
                    <div class="border-t border-rule px-6 py-4">
                        {{ $subscribers->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
</x-app-layout>
