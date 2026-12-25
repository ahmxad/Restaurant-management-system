<?php

namespace App\Models;

use Database\Factories\RestaurantSettingsFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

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
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'tagline', 'description', 'address_line', 'city', 'phone', 'email'])]
class RestaurantSettings extends Model
{
    /** @use HasFactory<RestaurantSettingsFactory> */
    use HasFactory;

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
}
