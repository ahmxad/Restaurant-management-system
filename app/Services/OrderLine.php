<?php

namespace App\Services;

use App\Enums\ItemAvailability;
use App\Models\AddOn;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * One size of a dish with its extras, at today's menu prices.
 */
readonly class OrderLine
{
    public MenuItem $item;

    /**
     * @param  Collection<int, AddOn>  $addOns
     * @param  bool  $hasUnknownAddOns  Whether an extra was asked for that the dish does not offer
     */
    public function __construct(
        public MenuItemVariant $variant,
        public Collection $addOns,
        public int $quantity,
        private bool $hasUnknownAddOns,
    ) {
        $this->item = $variant->item;
    }

    public function total(): int
    {
        return ($this->variant->price + (int) $this->addOns->sum('price')) * $this->quantity;
    }

    /**
     * Explain why this line cannot be ordered, or return nothing when it can.
     *
     * @param  CarbonImmutable|null  $servedAt  Also check the serving times at this moment
     */
    public function problem(CarbonImmutable $now, ?CarbonImmutable $servedAt = null): ?string
    {
        $name = $this->item->name;

        if (! $this->item->is_active || ! $this->item->category->is_active) {
            return "{$name} is no longer on the menu.";
        }

        if (! $this->variant->is_available || $this->item->availabilityAt($now) === ItemAvailability::SoldOut) {
            return "{$name}, {$this->variant->name}, is sold out.";
        }

        if ($this->hasUnknownAddOns || $this->addOns->contains('is_available', false)) {
            return "An extra you chose for {$name} is no longer available.";
        }

        foreach ($this->item->addOnGroups as $group) {
            $chosen = $this->addOns->where('add_on_group_id', $group->id)->count();

            if ($chosen < $group->min_selections || ($group->max_selections !== null && $chosen > $group->max_selections)) {
                return "For {$name}, check \"{$group->name}\": ".Str::lcfirst($group->rule()).'.';
            }
        }

        if ($servedAt !== null && $this->item->availabilityAt($servedAt) === ItemAvailability::OutsideSchedule) {
            $times = collect($this->item->servingTimes())->map(fn (string $days, string $hours) => "{$days}, {$hours}")->join('; ');

            return "{$name} is not served at that time. It is served {$times}.";
        }

        return null;
    }
}
