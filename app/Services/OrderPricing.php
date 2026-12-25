<?php

namespace App\Services;

use App\Models\MenuItemVariant;
use Illuminate\Support\Collection;

/**
 * Turns chosen IDs and quantities into priced lines. The website and the POS both price orders here,
 * and a price sent by a browser is never read.
 */
class OrderPricing
{
    /**
     * Price the selections and keep their keys. A size that was deleted is left out.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, array{variant_id: int, add_on_ids: list<int>, quantity: int}>  $selections
     * @return Collection<TKey, OrderLine>
     */
    public function lines(array $selections): Collection
    {
        $variants = MenuItemVariant::query()
            ->with(['item' => ['category', 'variants', 'schedules', 'addOnGroups.addOns']])
            ->findMany(array_column($selections, 'variant_id'))
            ->keyBy('id');

        $lines = [];

        foreach ($selections as $key => $selection) {
            $variant = $variants->get($selection['variant_id']);

            if ($variant === null) {
                continue;
            }

            $wanted = array_unique($selection['add_on_ids']);
            $addOns = $variant->item->addOnGroups->flatMap(fn ($group) => $group->addOns)->whereIn('id', $wanted)->values();

            $lines[$key] = new OrderLine($variant, $addOns, $selection['quantity'], $addOns->count() !== count($wanted));
        }

        return collect($lines);
    }
}
