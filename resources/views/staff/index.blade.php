<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="__('Staff')" icon="briefcase">
            @if ($deleted)
                {{ __('Deleted staff') }}
            @endif

            <x-slot name="actions">
                @if ($deleted)
                    <a href="{{ route('staff.index') }}" class="ui-button-quiet">
                        <x-icon name="users" class="h-[18px] w-[18px]" />
                        {{ __('Current staff') }}
                    </a>
                @else
                    <a href="{{ route('staff.index', ['status' => 'deleted']) }}" class="ui-button-quiet">
                        <x-icon name="archive" class="h-[18px] w-[18px]" />
                        {{ __('Deleted staff') }}
                    </a>
                @endif

                <button type="button" class="ui-button" x-data x-on:click="$dispatch('open-staff-form')">
                    <x-icon name="user-plus" class="h-[18px] w-[18px]" />
                    {{ __('Add employee') }}
                </button>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-5 px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <div class="ui-card">
            @if ($users->total() === 0)
                @if ($deleted)
                    <x-empty-state icon="archive" :title="__('No deleted staff members.')" />
                @else
                    <x-empty-state icon="briefcase" :title="__('No staff members yet.')">
                        <button type="button" class="ui-button ui-button-sm" x-data x-on:click="$dispatch('open-staff-form')">
                            <x-icon name="user-plus" class="h-4 w-4" />
                            {{ __('Add employee') }}
                        </button>
                    </x-empty-state>
                @endif
            @else
                {{-- relative: keeps the absolutely positioned sr-only labels inside the scroll area on small screens (GOTCHA-001). --}}
                <div class="relative overflow-x-auto">
                    <table class="ui-table">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('Name') }}</th>
                                <th scope="col">{{ __('Email') }}</th>
                                <th scope="col">{{ __('Role') }}</th>
                                <th scope="col">{{ __('Status') }}</th>
                                <th scope="col" class="text-end!"><span class="sr-only">{{ __('Actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($users as $user)
                                <tr>
                                    <td class="whitespace-nowrap">
                                        <span class="flex items-center gap-3">
                                            <x-user-avatar :user="$user" size="h-9 w-9 text-sm" />
                                            <span @class(['font-semibold', 'text-pine' => ! $deleted, 'text-pine/60' => $deleted])>{{ $user->name }}</span>
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap text-pine/80"><span dir="ltr">{{ $user->email }}</span></td>
                                    <td class="whitespace-nowrap">
                                        @if ($user->role === \App\Enums\UserRole::Admin)
                                            <span class="ui-badge ui-badge-citrus">
                                                <x-icon name="shield" class="h-3.5 w-3.5" />
                                                {{ __(ucfirst($user->role->value)) }}
                                            </span>
                                        @else
                                            <span class="ui-badge ui-badge-stone">
                                                <x-icon name="user" class="h-3.5 w-3.5" />
                                                {{ __(ucfirst($user->role->value)) }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap">
                                        @if ($deleted)
                                            <span class="ui-badge ui-badge-rose">
                                                <x-icon name="trash" class="h-3.5 w-3.5" />
                                                {{ __('Deleted on') }} <span dir="ltr" class="tabular-nums">{{ $user->deleted_at->format('Y-m-d') }}</span>
                                            </span>
                                        @else
                                            <x-status-badge :status="$user->is_active" />
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap text-end">
                                        @if ($deleted)
                                            <form method="POST" action="{{ route('staff.restore', $user) }}" data-confirm="{{ __('Restore this employee?') }}" data-confirm-button="{{ __('Restore') }}">
                                                @csrf
                                                @method('PATCH')

                                                <button type="submit" class="ui-button-quiet ui-button-sm">
                                                    <x-icon name="restore" class="h-4 w-4" />
                                                    {{ __('Restore') }}<span class="sr-only"> {{ $user->name }}</span>
                                                </button>
                                            </form>
                                        @elseif ($user->role === \App\Enums\UserRole::Employee && ! auth()->user()->is($user))
                                            <span class="inline-flex items-center gap-1">
                                                @if ($user->is_active)
                                                    <form method="POST" action="{{ route('staff.deactivate', $user) }}" data-confirm="{{ __('Deactivate this employee?') }}" data-confirm-button="{{ __('Deactivate') }}" data-confirm-tone="danger">
                                                        @csrf
                                                        @method('PATCH')

                                                        <button type="submit" class="ui-icon-button ui-icon-button-danger" title="{{ __('Deactivate') }}">
                                                            <x-icon name="power" class="h-[18px] w-[18px]" />
                                                            <span class="sr-only">{{ __('Deactivate') }} {{ $user->name }}</span>
                                                        </button>
                                                    </form>
                                                @else
                                                    <form method="POST" action="{{ route('staff.activate', $user) }}" data-confirm="{{ __('Reactivate this employee? They can sign in again.') }}" data-confirm-button="{{ __('Activate') }}">
                                                        @csrf
                                                        @method('PATCH')

                                                        <button type="submit" class="ui-button-quiet ui-button-sm" title="{{ __('Activate') }}">
                                                            <x-icon name="user-check" class="h-4 w-4" />
                                                            {{ __('Activate') }}<span class="sr-only"> {{ $user->name }}</span>
                                                        </button>
                                                    </form>
                                                @endif

                                                <form method="POST" action="{{ route('staff.destroy', $user) }}" data-confirm="{{ __('Delete this employee? They can no longer sign in. Their name stays on the records they made.') }}" data-confirm-button="{{ __('Delete') }}" data-confirm-tone="danger">
                                                    @csrf
                                                    @method('DELETE')

                                                    <button type="submit" class="ui-icon-button ui-icon-button-danger" title="{{ __('Delete') }}">
                                                        <x-icon name="trash" class="h-[18px] w-[18px]" />
                                                        <span class="sr-only">{{ __('Delete') }} {{ $user->name }}</span>
                                                    </button>
                                                </form>
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($users->hasPages())
                    <div class="border-t border-rule/70 px-5 py-4 sm:px-6">
                        {{ $users->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>

    <livewire:staff-form />
</x-app-layout>
