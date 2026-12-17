<button {{ $attributes->merge(['type' => 'button', 'class' => 'secondary']) }}>
    {{ $slot }}
</button>
