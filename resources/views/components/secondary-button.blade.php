<button {{ $attributes->merge(['type' => 'button', 'class' => 'ui-button-quiet disabled:cursor-not-allowed disabled:opacity-50']) }}>
    {{ $slot }}
</button>
