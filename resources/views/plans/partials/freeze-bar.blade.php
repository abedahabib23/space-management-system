{{--
    The plan's length as a thin line, with the part that can be frozen marked in floor tape.
    Decorative: the same facts are always written out next to it.
    $plan; $class sets the size (height and width), optional.
--}}
@php($freezeShare = $plan->duration_days > 0 ? min(100, max($plan->max_freeze_days > 0 ? 3 : 0, $plan->max_freeze_days / $plan->duration_days * 100)) : 0)

<span @class(['relative block overflow-hidden rounded-full bg-rule/70', $class ?? 'h-1.5 w-32']) aria-hidden="true">
    <span class="absolute inset-y-0 start-0 rounded-full bg-tape" style="width: {{ round($freezeShare, 2) }}%"></span>
</span>
