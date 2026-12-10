@props(['status'])

@if ($status)
    <div role="status" {{ $attributes->merge(['class' => 'flex items-start gap-2.5 rounded-lg border border-leaf/20 bg-leaf-soft px-4 py-3 text-sm font-medium text-leaf']) }}>
        <x-icon name="circle-check" class="mt-px h-[18px] w-[18px]" />
        <span>{{ $status }}</span>
    </div>
@endif
