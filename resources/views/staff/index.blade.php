<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Staff') }}
            </h2>

            <a href="{{ route('staff.create') }}" class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:bg-gray-700 active:bg-gray-900 focus:outline-hidden focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                {{ __('Add employee') }}
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-xs sm:rounded-lg">
                @if ($users->total() === 0)
                    <div class="p-6 text-gray-900">
                        {{ __('No staff members yet.') }}
                    </div>
                @else
                    {{-- relative: keeps the absolutely positioned sr-only labels inside the scroll area on small screens (GOTCHA-001). --}}
                    <div class="relative overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th scope="col" class="px-6 py-3 text-start font-medium text-gray-500 uppercase tracking-wider">{{ __('Name') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start font-medium text-gray-500 uppercase tracking-wider">{{ __('Email') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start font-medium text-gray-500 uppercase tracking-wider">{{ __('Role') }}</th>
                                    <th scope="col" class="px-6 py-3 text-start font-medium text-gray-500 uppercase tracking-wider">{{ __('Status') }}</th>
                                    <th scope="col" class="px-6 py-3 text-end font-medium text-gray-500 uppercase tracking-wider">{{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                @foreach ($users as $user)
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap text-gray-900">{{ $user->name }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-gray-700">{{ $user->email }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-gray-700">{{ __(ucfirst($user->role->value)) }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            @if ($user->is_active)
                                                <span class="text-green-700">{{ __('Active') }}</span>
                                            @else
                                                <span class="text-gray-500">{{ __('Inactive') }}</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-end">
                                            @if ($user->is_active && $user->role === \App\Enums\UserRole::Employee && ! auth()->user()->is($user))
                                                <form method="POST" action="{{ route('staff.deactivate', $user) }}" onsubmit="return confirm(@js(__('Deactivate this employee?')))">
                                                    @csrf
                                                    @method('PATCH')

                                                    <button type="submit" class="text-red-600 hover:text-red-800 font-medium focus:outline-hidden focus:underline">
                                                        {{ __('Deactivate') }}
                                                        <span class="sr-only">{{ $user->name }}</span>
                                                    </button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="p-6">
                        {{ $users->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
