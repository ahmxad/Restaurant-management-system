@php
    $colours = [
        'Coal 950' => 'bg-coal-950', 'Coal 900' => 'bg-coal-900', 'Coal 800' => 'bg-coal-800', 'Coal 700' => 'bg-coal-700',
        'Parchment 50' => 'bg-parchment-50', 'Parchment 100' => 'bg-parchment-100', 'Parchment 200' => 'bg-parchment-200', 'Parchment 300' => 'bg-parchment-300',
        'Saffron 300' => 'bg-saffron-300', 'Saffron 400' => 'bg-saffron-400', 'Saffron 500' => 'bg-saffron-500', 'Saffron 800' => 'bg-saffron-800',
        'Chilli 500' => 'bg-chilli-500', 'Chilli 700' => 'bg-chilli-700',
    ];
@endphp

{{-- Living reference for developers. The route is closed in production. --}}
<x-layouts::public title="Design system">
    <div class="ground-parchment py-16 lg:py-24">
        <div class="shell grid gap-20">
            <header>
                <h1 class="font-display text-display-lg">Design system</h1>
                <p class="mt-6 max-w-[60ch] text-xl leading-relaxed text-ash-on-parchment">
                    Tokens live in <code>resources/css/app.css</code>. Public pages use the <code>x-site</code> components. Forms and staff screens use Flux, which reads the same tokens.
                </p>
            </header>

            <section aria-labelledby="ds-colour">
                <h2 id="ds-colour" class="font-display text-display-md">Colour</h2>
                <ul class="mt-8 grid grid-cols-2 gap-4 sm:grid-cols-4 lg:grid-cols-7">
                    @foreach ($colours as $label => $class)
                        <li>
                            <div class="{{ $class }} h-24 rounded-lg border border-coal-950/15"></div>
                            <p class="mt-2 text-base">{{ $label }}</p>
                        </li>
                    @endforeach
                </ul>
            </section>

            <section aria-labelledby="ds-type">
                <h2 id="ds-type" class="font-display text-display-md">Type</h2>
                <div class="mt-8 grid gap-6">
                    <p class="font-display text-display-lg">Rakkas large</p>
                    <p class="font-display text-display-md">Rakkas medium</p>
                    <p class="font-display text-display-sm">Rakkas small</p>
                    <p class="max-w-[60ch] text-xl leading-relaxed">Anek Latin carries body text, forms and staff screens. Prices such as Rs 1,250 use the same face.</p>
                </div>
            </section>

            <section aria-labelledby="ds-actions">
                <h2 id="ds-actions" class="font-display text-display-md">Calls to action</h2>
                <div class="mt-8 flex flex-wrap gap-4">
                    <x-site.button href="#ds-actions">Primary</x-site.button>
                    <x-site.button href="#ds-actions" variant="outline">Outline</x-site.button>
                    <x-site.button href="#ds-actions" variant="coal">Coal</x-site.button>
                </div>
                <x-site.skewer class="mt-12 text-chilli-700" />
            </section>

            <section aria-labelledby="ds-interface">
                <h2 id="ds-interface" class="font-display text-display-md">Interface components</h2>
                <div class="mt-8 grid gap-6 lg:grid-cols-2">
                    @foreach (['light', 'dark'] as $mode)
                        <div @class([$mode, 'grid content-start gap-8 rounded-lg p-6 text-base sm:p-8', 'bg-parchment-50' => $mode === 'light', 'ground-coal' => $mode === 'dark'])>
                            <h3 class="font-display text-display-sm">{{ ucfirst($mode) }}</h3>

                            <div class="flex flex-wrap gap-3">
                                <flux:button variant="primary">Save</flux:button>
                                <flux:button>Cancel</flux:button>
                                <flux:button variant="danger">Delete</flux:button>
                                <flux:button variant="ghost">Skip</flux:button>
                                <flux:button disabled>Disabled</flux:button>
                            </div>

                            <div class="flex flex-wrap gap-3">
                                <flux:badge>Draft</flux:badge>
                                <flux:badge color="amber">Preparing</flux:badge>
                                <flux:badge color="green">Ready</flux:badge>
                                <flux:badge color="red">Cancelled</flux:badge>
                            </div>

                            <div class="grid gap-5">
                                <flux:input label="Dish name" placeholder="Chicken karahi" />
                                <flux:field>
                                    <flux:label>Phone number</flux:label>
                                    <flux:input invalid value="0300" aria-describedby="phone-error-{{ $mode }}" />
                                    <flux:error id="phone-error-{{ $mode }}" message="Enter the full phone number." />
                                </flux:field>
                                <flux:select label="Serving">
                                    <flux:select.option>Half plate</flux:select.option>
                                    <flux:select.option>Full plate</flux:select.option>
                                </flux:select>
                                <flux:textarea label="Kitchen note" rows="2" />
                                <flux:checkbox label="Available today" checked />
                            </div>

                            <flux:card>
                                <flux:heading size="lg">Card</flux:heading>
                                <flux:text class="mt-2 text-base">Groups one record or one decision.</flux:text>
                                <flux:modal.trigger name="ds-dialog-{{ $mode }}">
                                    <flux:button class="mt-5">Open dialog</flux:button>
                                </flux:modal.trigger>
                            </flux:card>

                            <flux:modal name="ds-dialog-{{ $mode }}" class="max-w-md">
                                <flux:heading size="lg">Cancel this order?</flux:heading>
                                <flux:text class="mt-2 text-base">A dialog states the result before asking for confirmation.</flux:text>
                                <div class="mt-6 flex justify-end gap-3">
                                    <flux:modal.close><flux:button variant="ghost">Keep order</flux:button></flux:modal.close>
                                    <flux:modal.close><flux:button variant="danger">Cancel order</flux:button></flux:modal.close>
                                </div>
                            </flux:modal>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>
    </div>
</x-layouts::public>
