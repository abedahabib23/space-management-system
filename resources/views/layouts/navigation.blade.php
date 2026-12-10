<nav x-data="{ open: false }" class="bg-pine">
    <!-- Primary Navigation Menu -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex">
                <!-- Logo -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-2.5 rounded-sm text-base font-semibold tracking-tight text-white focus:outline-hidden focus-visible:ring-2 focus-visible:ring-tape">
                        <x-application-logo class="h-8 w-8 text-sage" />
                        {{ __(config('app.name', 'Laravel')) }}
                    </a>
                </div>

                <!-- Navigation Links (wide screens; below lg the menu button opens the same links) -->
                <div class="hidden gap-8 lg:-my-px lg:ms-10 lg:flex">
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" icon="dashboard">
                        {{ __('Dashboard') }}
                    </x-nav-link>
                    <x-nav-link :href="route('subscribers.index')" :active="request()->routeIs('subscribers.*')" icon="users">
                        {{ __('Subscribers') }}
                    </x-nav-link>
                    <x-nav-link :href="route('subscriptions.index')" :active="request()->routeIs('subscriptions.*')" icon="calendar-check">
                        {{ __('Subscriptions') }}
                    </x-nav-link>
                    <x-nav-link :href="route('plans.index')" :active="request()->routeIs('plans.*')" icon="layers">
                        {{ __('Plans') }}
                    </x-nav-link>
                    @can('manage-staff')
                        <x-nav-link :href="route('staff.index')" :active="request()->routeIs('staff.*')" icon="briefcase">
                            {{ __('Staff') }}
                        </x-nav-link>
                    @endcan
                </div>
            </div>

            <!-- Settings Dropdown -->
            <div class="hidden lg:flex lg:items-center lg:gap-4 lg:ms-6">
                <x-locale-switch class="inline-flex items-center gap-1.5 whitespace-nowrap px-1 py-2 text-sage transition-colors hover:text-white focus-visible:ring-citrus" />

                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center gap-2 whitespace-nowrap rounded-md px-3 py-2 text-sm font-medium leading-4 text-sage transition-colors hover:text-white focus:outline-hidden focus-visible:ring-2 focus-visible:ring-tape">
                            <x-user-avatar :user="Auth::user()" size="h-7 w-7 text-xs" />
                            <div>{{ Auth::user()->name }}</div>

                            <x-icon name="chevron-down" class="h-4 w-4" />
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile.edit')">
                            <x-icon name="user" class="h-4 w-4 text-pine/60" />
                            {{ __('Profile') }}
                        </x-dropdown-link>

                        <!-- Authentication -->
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf

                            <x-dropdown-link :href="route('logout')"
                                    onclick="event.preventDefault();
                                                this.closest('form').submit();">
                                <x-icon name="log-out" class="h-4 w-4 text-pine/60" />
                                {{ __('Log Out') }}
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center gap-2 lg:hidden">
                <x-locale-switch class="px-2 py-2 text-sage transition-colors hover:text-white focus-visible:ring-tape" />

                <button @click="open = ! open" :aria-expanded="open.toString()" aria-label="{{ __('Menu') }}" class="inline-flex items-center justify-center rounded-md p-2 text-sage transition-colors hover:bg-pine-soft hover:text-white focus:outline-hidden focus-visible:ring-2 focus-visible:ring-tape">
                    <x-icon name="menu" class="h-6 w-6" x-show="! open" />
                    <x-icon name="x" class="h-6 w-6" x-show="open" x-cloak />
                </button>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    <div :class="{'block': open, 'hidden': ! open}" class="hidden lg:hidden">
        <div class="pt-2 pb-3 space-y-1">
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" icon="dashboard">
                {{ __('Dashboard') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('subscribers.index')" :active="request()->routeIs('subscribers.*')" icon="users">
                {{ __('Subscribers') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('subscriptions.index')" :active="request()->routeIs('subscriptions.*')" icon="calendar-check">
                {{ __('Subscriptions') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('plans.index')" :active="request()->routeIs('plans.*')" icon="layers">
                {{ __('Plans') }}
            </x-responsive-nav-link>
            @can('manage-staff')
                <x-responsive-nav-link :href="route('staff.index')" :active="request()->routeIs('staff.*')" icon="briefcase">
                    {{ __('Staff') }}
                </x-responsive-nav-link>
            @endcan
        </div>

        <!-- Responsive Settings Options -->
        <div class="border-t border-pine-soft pb-1 pt-4">
            <div class="flex items-center gap-3 px-4">
                <x-user-avatar :user="Auth::user()" size="h-10 w-10 text-base" />
                <div>
                    <div class="text-base font-medium text-white">{{ Auth::user()->name }}</div>
                    <div class="text-sm font-medium text-sage">{{ Auth::user()->email }}</div>
                </div>
            </div>

            <div class="mt-3 space-y-1">
                <x-responsive-nav-link :href="route('profile.edit')" icon="user">
                    {{ __('Profile') }}
                </x-responsive-nav-link>

                <!-- Authentication -->
                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <x-responsive-nav-link :href="route('logout')" icon="log-out"
                            onclick="event.preventDefault();
                                        this.closest('form').submit();">
                        {{ __('Log Out') }}
                    </x-responsive-nav-link>
                </form>
            </div>
        </div>
    </div>
</nav>
