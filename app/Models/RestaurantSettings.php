<?php

namespace App\Models;

use App\Services\ImageStore;
use App\Services\OpeningSchedule;
use Carbon\CarbonImmutable;
use Database\Factories\RestaurantSettingsFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * The single row of business details. Resolve it from the container to reuse one query per request.
 *
 * @property int $id
 * @property string $name
 * @property string|null $tagline
 * @property string|null $description
 * @property string|null $address_line
 * @property string|null $city
 * @property string|null $phone
 * @property string|null $email
 * @property string $currency
 * @property string $currency_symbol
 * @property int $currency_decimals
 * @property string $timezone
 * @property int $reservation_minutes How long a reservation keeps its table
 * @property int $loyalty_spend_per_point Money that earns one point. Zero switches loyalty off.
 * @property int $loyalty_point_value What one point is worth
 * @property int $loyalty_expiry_days Zero means that points never expire
 * @property string|null $logo_path
 * @property string|null $dine_in_note
 * @property string|null $pickup_note
 * @property string|null $delivery_note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'name', 'tagline', 'description', 'address_line', 'city', 'phone', 'email',
    'currency', 'currency_symbol', 'currency_decimals', 'timezone', 'reservation_minutes',
    'loyalty_spend_per_point', 'loyalty_point_value', 'loyalty_expiry_days',
    'logo_path', 'dine_in_note', 'pickup_note', 'delivery_note',
])]
class RestaurantSettings extends Model
{
    /** @use HasFactory<RestaurantSettingsFactory> */
    use HasFactory;

    public const string PHONE_PATTERN = '/^\+?[\d\s()-]{7,20}$/D';

    /** Mirrors the database defaults, because the fallback is never saved. */
    protected $attributes = [
        'currency' => 'PKR',
        'currency_symbol' => 'Rs',
        'currency_decimals' => 2,
        'timezone' => 'Asia/Karachi',
        'reservation_minutes' => 90,
        'loyalty_spend_per_point' => 0,
        'loyalty_point_value' => 0,
        'loyalty_expiry_days' => 365,
    ];

    /**
     * Get the saved settings, or an unsaved fallback when none exist yet.
     */
    public static function current(): self
    {
        return self::query()->firstOrNew([], ['name' => config('app.name')]);
    }

    /**
     * Get the address on one line.
     */
    public function fullAddress(): string
    {
        return implode(', ', array_filter([$this->address_line, $this->city]));
    }

    /**
     * Get the phone number as a link target.
     */
    public function phoneUri(): string
    {
        return 'tel:'.preg_replace('/[^\d+]/', '', (string) $this->phone);
    }

    /**
     * Get the uploaded logo at a small size, or nothing when the brand mark should be used.
     */
    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url(ImageStore::thumbnail($this->logo_path)) : null;
    }

    /**
     * Write a moment in the restaurant's timezone, such as "Friday 25 December, 1:30 pm".
     */
    public function formatDateTime(CarbonImmutable $moment): string
    {
        $local = $moment->timezone($this->timezone);

        return $local->format('l j F').', '.OpeningSchedule::formatTime($local);
    }

    /**
     * Get the pattern for a price typed in whole currency units, such as "1250.50".
     */
    public function pricePattern(): string
    {
        return $this->currency_decimals > 0
            ? "/^\d{1,7}(\.\d{1,{$this->currency_decimals}})?$/D"
            : '/^\d{1,7}$/D';
    }

    /**
     * Convert a typed price that matches the pattern to the smallest currency unit, without floats.
     */
    public function parseMoney(string $price): int
    {
        [$whole, $fraction] = [...explode('.', $price), ''];

        return (int) ($whole.str_pad($fraction, $this->currency_decimals, '0'));
    }

    /**
     * Write an amount the way it is typed in a price field.
     */
    public function moneyInput(int $amount): string
    {
        $unit = 10 ** $this->currency_decimals;
        $fraction = $amount % $unit;

        return intdiv($amount, $unit)
            .($fraction > 0 ? '.'.str_pad((string) $fraction, $this->currency_decimals, '0', STR_PAD_LEFT) : '');
    }

    /**
     * Format an amount in the smallest currency unit, using integer arithmetic only.
     */
    public function formatMoney(int $amount): string
    {
        $unit = 10 ** $this->currency_decimals;
        $fraction = abs($amount) % $unit;

        return ($amount < 0 ? '-' : '')
            .$this->currency_symbol.' '
            .number_format(intdiv(abs($amount), $unit))
            .($fraction > 0 ? '.'.str_pad((string) $fraction, $this->currency_decimals, '0', STR_PAD_LEFT) : '');
    }
}
