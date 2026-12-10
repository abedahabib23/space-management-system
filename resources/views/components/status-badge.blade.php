@props(['status'])

{{-- One badge for every status in the app: subscription, payment, freeze, or active/inactive (bool).
     Colour and icon say the same thing, so it reads without colour too. --}}
@php
    [$tone, $icon, $label] = match (true) {
        $status instanceof \App\Enums\SubscriptionStatus => match ($status) {
            \App\Enums\SubscriptionStatus::PendingPayment => ['citrus', 'hourglass', $status->label()],
            \App\Enums\SubscriptionStatus::Scheduled => ['sky', 'calendar-clock', $status->label()],
            \App\Enums\SubscriptionStatus::Active => ['leaf', 'circle-check', $status->label()],
            \App\Enums\SubscriptionStatus::Frozen => ['ice', 'snowflake', $status->label()],
            \App\Enums\SubscriptionStatus::Expired => ['stone', 'calendar-x', $status->label()],
            \App\Enums\SubscriptionStatus::Cancelled => ['rose', 'ban', $status->label()],
        },
        $status instanceof \App\Enums\PaymentStatus => match ($status) {
            \App\Enums\PaymentStatus::Confirmed => ['leaf', 'circle-check', $status->label()],
            \App\Enums\PaymentStatus::Voided => ['rose', 'ban', $status->label()],
        },
        $status instanceof \App\Enums\FreezeStatus => match ($status) {
            \App\Enums\FreezeStatus::Planned => ['sky', 'calendar-clock', $status->label()],
            \App\Enums\FreezeStatus::Running => ['ice', 'snowflake', $status->label()],
            \App\Enums\FreezeStatus::Ended => ['stone', 'check', $status->label()],
            \App\Enums\FreezeStatus::Cancelled => ['rose', 'ban', $status->label()],
        },
        default => $status ? ['leaf', 'circle-check', __('Active')] : ['stone', 'power', __('Inactive')],
    };
@endphp

<span {{ $attributes->class(['ui-badge', 'ui-badge-'.$tone]) }}>
    <x-icon :name="$icon" class="h-3.5 w-3.5" />
    {{ $label }}
</span>
