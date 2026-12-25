<?php

namespace App\Models;

use App\Concerns\HasPublicImage;
use App\Concerns\HasSlug;
use App\Enums\Allergen;
use App\Enums\DietaryLabel;
use App\Enums\ItemAvailability;
use App\Enums\SpiceLevel;
use Carbon\CarbonImmutable;
use Database\Factories\MenuItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int $menu_category_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string|null $image_path
 * @property SpiceLevel|null $spice_level
 * @property int|null $preparation_minutes
 * @property Collection<int, DietaryLabel> $dietary_labels
 * @property Collection<int, Allergen> $allergens
 * @property bool $is_active
 * @property bool $is_sold_out
 * @property bool $is_featured
 * @property int $position
 * @property-read MenuCategory $category
 * @property-read EloquentCollection<int, MenuItemVariant> $variants
 * @property-read EloquentCollection<int, AddOnGroup> $addOnGroups
 * @property-read EloquentCollection<int, MenuItemSchedule> $schedules
 */
#[Fillable([
    'menu_category_id', 'name', 'slug', 'description', 'image_path', 'spice_level', 'preparation_minutes',
    'dietary_labels', 'allergens', 'is_active', 'is_sold_out', 'is_featured', 'position',
])]
class MenuItem extends Model
{
    /** @use HasFactory<MenuItemFactory> */
    use HasFactory, HasPublicImage, HasSlug;

    protected $attributes = [
        'dietary_labels' => '[]',
        'allergens' => '[]',
    ];

    /**
     * @return BelongsTo<MenuCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'menu_category_id');
    }

    /**
     * @return HasMany<MenuItemVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(MenuItemVariant::class)->orderBy('position')->orderBy('price');
    }

    /**
     * @return BelongsToMany<AddOnGroup, $this>
     */
    public function addOnGroups(): BelongsToMany
    {
        return $this->belongsToMany(AddOnGroup::class)->withPivot('position')->orderByPivot('position');
    }

    /**
     * @return HasMany<MenuItemSchedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(MenuItemSchedule::class)->orderBy('weekday')->orderBy('starts_at');
    }

    /**
     * Limit to items guests may see. An item without a variant has no price, so it stays hidden.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visible(Builder $query): void
    {
        $query->where('is_active', true)
            ->whereRelation('category', 'is_active', true)
            ->whereHas('variants');
    }

    /**
     * Limit to items where every word appears in the name, description or category.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $terms): void
    {
        foreach (preg_split('/\s+/', $terms, flags: PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $pattern = '%'.addcslashes($word, '\\%_').'%';

            $query->where(fn (Builder $match) => $match
                ->whereLike('name', $pattern)
                ->orWhereLike('description', $pattern)
                ->orWhereHas('category', fn (Builder $category) => $category->whereLike('name', $pattern)));
        }
    }

    /**
     * Limit to items that suit a diet. Vegan food also suits vegetarians.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function suitableFor(Builder $query, DietaryLabel $diet): void
    {
        $query->where(fn (Builder $match) => $match
            ->whereJsonContains('dietary_labels', $diet->value)
            ->orWhereJsonContains('dietary_labels', DietaryLabel::Vegan->value));
    }

    /**
     * Decide whether the item can be ordered at the given moment. An item without schedules is always served.
     */
    public function availabilityAt(CarbonImmutable $moment): ItemAvailability
    {
        if ($this->is_sold_out || $this->variants->doesntContain('is_available', true)) {
            return ItemAvailability::SoldOut;
        }

        $served = $this->schedules->isEmpty()
            || $this->schedules->contains(fn (MenuItemSchedule $schedule) => $schedule->windowAt($moment) !== null);

        return $served ? ItemAvailability::Available : ItemAvailability::OutsideSchedule;
    }

    /**
     * Get the lowest price a guest can pay now, or the lowest listed price when nothing is available.
     */
    public function startingPrice(): int
    {
        $available = $this->variants->where('is_available', true);

        return (int) ($available->isEmpty() ? $this->variants : $available)->min('price');
    }

    /**
     * List the days for each serving time, from Monday.
     *
     * @return array<string, string>
     */
    public function servingTimes(): array
    {
        return $this->schedules
            ->sortBy(fn (MenuItemSchedule $schedule) => ($schedule->weekday + 6) % 7)
            ->groupBy(fn (MenuItemSchedule $schedule) => $schedule->label())
            ->map(fn (Collection $schedules) => $schedules
                ->map(fn (MenuItemSchedule $schedule) => CarbonImmutable::getDays()[$schedule->weekday])
                ->join(', ', ' and '))
            ->all();
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'spice_level' => SpiceLevel::class,
            'dietary_labels' => AsEnumCollection::of(DietaryLabel::class),
            'allergens' => AsEnumCollection::of(Allergen::class),
            'is_active' => 'boolean',
            'is_sold_out' => 'boolean',
            'is_featured' => 'boolean',
        ];
    }
}
