<?php

use App\Concerns\NormalizesInput;
use App\Concerns\UploadsImage;
use App\Models\RestaurantSettings;
use App\Services\ImageStore;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Restaurant details')] class extends Component {
    use NormalizesInput, UploadsImage;

    /** @var array<string, string|int|null> */
    public array $details = [];

    public string $spendPerPoint = '';

    public string $pointValue = '';

    public function boot(): void
    {
        $this->authorize('manage-settings');
    }

    public function mount(RestaurantSettings $settings): void
    {
        $this->details = $settings->only([
            'name', 'tagline', 'description', 'address_line', 'city', 'phone', 'email',
            'currency', 'currency_symbol', 'timezone', 'reservation_minutes', 'loyalty_expiry_days', 'dine_in_note', 'pickup_note', 'delivery_note',
        ]);
        $this->spendPerPoint = $settings->moneyInput($settings->loyalty_spend_per_point);
        $this->pointValue = $settings->moneyInput($settings->loyalty_point_value);
    }

    public function save(RestaurantSettings $settings): void
    {
        $data = $this->validate([
            'details.name' => ['required', 'string', 'max:60'],
            'details.tagline' => ['nullable', 'string', 'max:100'],
            'details.description' => ['nullable', 'string', 'max:300'],
            'details.address_line' => ['nullable', 'string', 'max:150'],
            'details.city' => ['nullable', 'string', 'max:80'],
            'details.phone' => ['nullable', 'regex:'.RestaurantSettings::PHONE_PATTERN],
            'details.email' => ['nullable', 'email', 'max:255'],
            'details.currency' => ['required', 'regex:/^[A-Z]{3}$/D'],
            'details.currency_symbol' => ['required', 'string', 'max:8'],
            'details.timezone' => ['required', 'timezone:all'],
            'details.reservation_minutes' => ['required', 'integer', 'between:30,480'],
            'details.loyalty_expiry_days' => ['required', 'integer', 'between:0,3650'],
            'spendPerPoint' => ['required', 'regex:'.$settings->pricePattern()],
            'pointValue' => ['required', 'regex:'.$settings->pricePattern()],
            'details.dine_in_note' => ['nullable', 'string', 'max:300'],
            'details.pickup_note' => ['nullable', 'string', 'max:300'],
            'details.delivery_note' => ['nullable', 'string', 'max:300'],
            'image' => ImageStore::rules(),
        ], [
            'spendPerPoint.*' => 'Enter an amount such as 100, or 0 to switch points off.',
            'pointValue.*' => 'Enter an amount such as 1.',
            'details.phone.regex' => 'Enter a phone number such as +92 300 0000000.',
            'details.currency.regex' => 'Enter the three-letter currency code in capitals, such as PKR.',
        ], collect($this->details)->mapWithKeys(fn ($value, string $field) => ["details.{$field}" => str_replace('_', ' ', $field)])->all());

        $this->saveWithImage($settings->logo_path, 'brand', fn (?string $path) => $settings->fill([
            ...$data['details'],
            'loyalty_spend_per_point' => $settings->parseMoney($data['spendPerPoint']),
            'loyalty_point_value' => $settings->parseMoney($data['pointValue']),
            'logo_path' => $path,
        ])->save());

        Flux::toast(variant: 'success', text: 'Restaurant details saved.');
        $this->redirectRoute('admin.settings', navigate: true);
    }
}; ?>

@inject('restaurant', 'App\Models\RestaurantSettings')

<section>
    <x-admin.heading title="Restaurant details" description="The name, contact details and notes used across the website." />

    <form wire:submit="save" class="grid max-w-2xl gap-10">
        <div class="grid gap-6">
            <flux:heading size="lg" level="2">Identity</flux:heading>
            <flux:input wire:model="details.name" label="Name" maxlength="60" required />
            <flux:input wire:model="details.tagline" label="Tagline" maxlength="100" />
            <flux:textarea wire:model="details.description" label="Description" description:trailing="Search engines and shared links show this." maxlength="300" rows="3" />
            <x-admin.image-field :$image :current="$restaurant->logoUrl()" :removing="$removeImage" label="Logo" />
        </div>

        <div class="grid gap-6">
            <flux:heading size="lg" level="2">Contact</flux:heading>
            <flux:input wire:model="details.address_line" label="Address" maxlength="150" />
            <flux:input wire:model="details.city" label="City" maxlength="80" />
            <flux:input wire:model="details.phone" type="tel" label="Phone" maxlength="21" />
            <flux:input wire:model="details.email" type="email" label="Email" maxlength="255" />
        </div>

        <div class="grid gap-6">
            <flux:heading size="lg" level="2">Service notes</flux:heading>
            <flux:text>An empty note hides that service on the website.</flux:text>
            <flux:textarea wire:model="details.dine_in_note" label="Dine-in" maxlength="300" rows="2" />
            <flux:textarea wire:model="details.pickup_note" label="Pickup" maxlength="300" rows="2" />
            <flux:textarea wire:model="details.delivery_note" label="Delivery" maxlength="300" rows="2" />
        </div>

        <div class="grid gap-6">
            <flux:heading size="lg" level="2">Bookings, currency and time</flux:heading>
            <flux:input wire:model="details.reservation_minutes" type="number" min="30" max="480" step="15" label="Minutes per reservation" description:trailing="How long a reservation keeps its table. Existing reservations do not change." required />
            <flux:text>Changing the currency does not convert prices.</flux:text>
            <div class="grid gap-6 sm:grid-cols-2">
                <flux:input wire:model="details.currency" label="Currency code" maxlength="3" required />
                <flux:input wire:model="details.currency_symbol" label="Currency symbol" maxlength="8" required />
            </div>
            <flux:select wire:model="details.timezone" label="Timezone" description:trailing="Opening hours and serving times follow this clock." required>
                @foreach (timezone_identifiers_list() as $timezone)
                    <flux:select.option value="{{ $timezone }}">{{ $timezone }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="grid gap-6">
            <flux:heading size="lg" level="2">Loyalty points</flux:heading>
            <flux:text>A guest earns points when an order is completed. Staff use them at the point of sale.</flux:text>
            <div class="grid items-start gap-6 sm:grid-cols-2">
                <flux:input wire:model="spendPerPoint" label="Food that earns one point ({{ $restaurant->currency_symbol }})" description:trailing="0 switches earning off." inputmode="decimal" autocomplete="off" required />
                <flux:input wire:model="pointValue" label="One point is worth ({{ $restaurant->currency_symbol }})" description:trailing="0 means that points cannot be used." inputmode="decimal" autocomplete="off" required />
            </div>
            <flux:input wire:model="details.loyalty_expiry_days" type="number" min="0" max="3650" label="Days until points expire" description:trailing="0 means never. Points that guests already have do not change." required />
        </div>

        <div>
            <flux:button type="submit" variant="primary">Save details</flux:button>
        </div>
    </form>
</section>
