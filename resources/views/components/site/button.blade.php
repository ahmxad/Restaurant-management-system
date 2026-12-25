@props(['variant' => 'primary'])

{{-- The large call to action for public pages. Forms and staff screens use flux:button. --}}
<a {{ $attributes->class([
    'group inline-flex min-h-14 items-center justify-center gap-3 rounded-lg px-7 text-lg font-semibold transition duration-200 active:translate-y-px',
    'bg-saffron-400 text-coal-950 hover:bg-saffron-300' => $variant === 'primary',
    'border-2 border-current hover:bg-parchment-100 hover:text-coal-950' => $variant === 'outline',
    'bg-coal-950 text-parchment-100 hover:bg-coal-800' => $variant === 'coal',
]) }}>
    {{ $slot }}
</a>
