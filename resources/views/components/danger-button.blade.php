<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex h-11 items-center justify-center gap-2 rounded-md bg-red-700 px-5 text-[15px] font-semibold text-white transition-colors hover:bg-red-800 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-red-700 focus-visible:ring-offset-2 focus-visible:ring-offset-paper disabled:cursor-not-allowed disabled:opacity-50']) }}>
    {{ $slot }}
</button>
