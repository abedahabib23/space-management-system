<button {{ $attributes->merge(['type' => 'submit', 'class' => 'ui-button disabled:cursor-not-allowed disabled:opacity-50']) }}>
    {{ $slot }}
</button>
