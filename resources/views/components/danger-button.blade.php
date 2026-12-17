<button {{ $attributes->merge(['type' => 'submit', 'class' => 'danger']) }}>
    {{ $slot }}
</button>
