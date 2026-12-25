<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A guest, recognised by phone number. Guests have no account and the number is not verified,
 * so nothing here may be shown to someone who only types a number.
 *
 * @property int $id
 * @property string $phone_key
 * @property string $name
 * @property string $phone
 * @property string|null $note
 * @property CarbonImmutable $created_at
 * @property-read CarbonImmutable|null $orders_max_created_at Only on the customer list
 */
#[Fillable(['phone_key', 'name', 'phone', 'note'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /**
     * shortcut: numbers from two countries that share their last ten digits count as one person,
     * store full international numbers when the restaurant sells abroad.
     */
    public static function phoneKey(string $phone): string
    {
        return substr((string) preg_replace('/\D/', '', $phone), -10);
    }

    public static function withPhone(?string $phone): ?self
    {
        return blank($phone) ? null : self::query()->where('phone_key', self::phoneKey($phone))->first();
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<LoyaltyEntry, $this>
     */
    public function loyaltyEntries(): HasMany
    {
        return $this->hasMany(LoyaltyEntry::class);
    }

    /**
     * Get the points that can be used now.
     */
    public function points(): int
    {
        return (int) $this->loyaltyEntries()->usable()->sum('remaining');
    }
}
