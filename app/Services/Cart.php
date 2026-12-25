<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The guest's order before checkout. The session keeps only IDs and quantities, so prices are always current.
 */
class Cart
{
    public const int MAX_QUANTITY = 20;

    private const int MAX_LINES = 30;

    /**
     * @param  string  $name  The session key. The POS has its own cart, so staff can also browse the website.
     */
    public function __construct(
        private readonly OrderPricing $pricing,
        private readonly OpeningSchedule $schedule,
        private readonly string $name = 'cart',
        private readonly int $maxQuantity = self::MAX_QUANTITY,
    ) {}

    /**
     * Add a dish. The same size with the same extras joins the line that is already there.
     *
     * @param  list<int>  $addOnIds
     *
     * @throws ValidationException
     */
    public function add(int $variantId, array $addOnIds, int $quantity): void
    {
        sort($addOnIds);
        $selections = $this->selections();
        $id = md5($variantId.':'.implode(',', $addOnIds));
        $quantity = max(1, $quantity) + ($selections[$id]['quantity'] ?? 0);

        $selections[$id] = ['variant_id' => $variantId, 'add_on_ids' => $addOnIds, 'quantity' => $quantity];
        $line = $this->pricing->lines([$id => $selections[$id]])->first();

        $problem = match (true) {
            $line === null => 'This size is no longer on the menu.',
            $quantity > $this->maxQuantity => 'You can order up to '.$this->maxQuantity.' of the same dish online. Call us for more.',
            count($selections) > self::MAX_LINES => 'Your order is full. Call us for a larger one.',
            default => $line->problem($this->schedule->now()),
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['cart' => $problem]);
        }

        session(["{$this->name}.lines" => $selections]);
        // Made now and not at checkout, where two tabs opened at once could each make their own.
        $this->key();
    }

    /**
     * Change how many of a line are wanted. Zero removes it.
     */
    public function setQuantity(string $id, int $quantity): void
    {
        $selections = $this->selections();

        if (! isset($selections[$id])) {
            return;
        }

        $selections[$id]['quantity'] = min($quantity, $this->maxQuantity);

        if ($quantity < 1) {
            unset($selections[$id]);
        }

        session(["{$this->name}.lines" => $selections]);
    }

    /**
     * Get the priced lines, and forget any whose size was deleted from the menu.
     *
     * @return Collection<string, OrderLine>
     */
    public function lines(): Collection
    {
        $selections = $this->selections();
        $lines = $this->pricing->lines($selections);

        if ($lines->count() < count($selections)) {
            session(["{$this->name}.lines" => array_intersect_key($selections, $lines->all())]);
        }

        return $lines;
    }

    /**
     * @return array<string, array{variant_id: int, add_on_ids: list<int>, quantity: int}>
     */
    public function selections(): array
    {
        return session("{$this->name}.lines", []);
    }

    /**
     * Count the dishes without a database query, because every public page shows it.
     */
    public function count(): int
    {
        return array_sum(array_column($this->selections(), 'quantity'));
    }

    /**
     * Get the random key that lets this cart become one order only. Afterwards it is the guest's tracking link.
     */
    public function key(): string
    {
        return session("{$this->name}.key") ?? $this->renewKey();
    }

    public function renewKey(): string
    {
        session(["{$this->name}.key" => $key = (string) Str::uuid()]);

        return $key;
    }

    public function clear(): void
    {
        session()->forget($this->name);
    }
}
