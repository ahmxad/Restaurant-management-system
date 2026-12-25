<?php

namespace App\Enums;

/**
 * The life of an order. These are the only transition rules; ChangeOrderStatus applies them.
 */
enum OrderStatus: string
{
    case Placed = 'placed';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case OutForDelivery = 'out_for_delivery';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /**
     * Get the next step when all goes well, or nothing when the order is finished.
     */
    public function forward(OrderType $type): ?self
    {
        return match ($this) {
            self::Placed => self::Preparing,
            self::Preparing => self::Ready,
            self::Ready => $type === OrderType::Delivery ? self::OutForDelivery : self::Completed,
            self::OutForDelivery => self::Completed,
            self::Completed, self::Cancelled => null,
        };
    }

    public function canBecome(self $status, OrderType $type): bool
    {
        return ! $this->isFinal() && ($status === self::Cancelled || $status === $this->forward($type));
    }

    public function isFinal(): bool
    {
        return in_array($this, self::finals(), true);
    }

    /**
     * @return list<self>
     */
    public static function finals(): array
    {
        return [self::Completed, self::Cancelled];
    }

    public function label(): string
    {
        return match ($this) {
            self::Placed => 'Placed',
            self::Preparing => 'Preparing',
            self::Ready => 'Ready',
            self::OutForDelivery => 'Out for delivery',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }

    /**
     * Get the badge colour on staff screens. The label always stands next to it.
     */
    public function color(): string
    {
        return match ($this) {
            self::Placed => 'amber',
            self::Preparing => 'orange',
            self::Ready => 'green',
            self::OutForDelivery => 'blue',
            self::Completed => 'zinc',
            self::Cancelled => 'red',
        };
    }
}
