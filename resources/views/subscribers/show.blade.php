<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('subscribers.index') }}" class="ui-link">{{ __('Subscribers') }}</a>

        <div class="mt-2 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl font-semibold tracking-tight">{{ $subscriber->full_name }}</h1>
                <p class="mt-2 inline-flex items-center gap-2 text-[15px] text-pine/80">
                    <span @class(['ui-desk', 'ui-desk-on' => $subscriber->is_active]) aria-hidden="true"></span>
                    {{ $subscriber->is_active ? __('Active') : __('Inactive') }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('subscribers.edit', $subscriber) }}" class="ui-button-quiet">{{ __('Edit') }}</a>

                @can('toggle-subscriber')
                    @if ($subscriber->is_active)
                        <form method="POST" action="{{ route('subscribers.deactivate', $subscriber) }}" onsubmit="return confirm(@js(__('Deactivate this subscriber?')))">
                            @csrf
                            @method('PATCH')

                            <button type="submit" class="ui-button-danger">{{ __('Deactivate') }}</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('subscribers.activate', $subscriber) }}" onsubmit="return confirm(@js(__('Activate this subscriber?')))">
                            @csrf
                            @method('PATCH')

                            <button type="submit" class="ui-button">{{ __('Activate') }}</button>
                        </form>
                    @endif
                @endcan
            </div>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 pb-16 pt-6 sm:px-6 lg:px-8">
        <div class="ui-panel p-6 sm:p-8">
            <dl class="grid grid-cols-1 gap-x-10 gap-y-6 text-[15px] sm:grid-cols-3">
                <div>
                    <dt class="text-sm text-pine/60">{{ __('Phone') }}</dt>
                    <dd class="mt-1 font-medium tabular-nums"><span dir="ltr">{{ $subscriber->phone }}</span></dd>
                </div>

                <div class="sm:col-span-2">
                    <dt class="text-sm text-pine/60">{{ __('Email') }}</dt>
                    <dd class="mt-1 font-medium">{{ $subscriber->email ?? '—' }}</dd>
                </div>

                <div class="sm:col-span-3">
                    <dt class="text-sm text-pine/60">{{ __('Notes') }}</dt>
                    <dd class="mt-1 max-w-prose whitespace-pre-line">{{ $subscriber->notes ?? '—' }}</dd>
                </div>
            </dl>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <section aria-labelledby="subscriptions-heading" class="ui-panel p-6 sm:p-8">
                <h2 id="subscriptions-heading" class="text-lg font-semibold">{{ __('Subscriptions') }}</h2>
                <p class="mt-2 text-[15px] text-pine/70">{{ __('No subscriptions yet.') }}</p>
            </section>

            <section aria-labelledby="payments-heading" class="ui-panel p-6 sm:p-8">
                <h2 id="payments-heading" class="text-lg font-semibold">{{ __('Payments') }}</h2>
                <p class="mt-2 text-[15px] text-pine/70">{{ __('No payments yet.') }}</p>
            </section>
        </div>
    </div>
</x-app-layout>
