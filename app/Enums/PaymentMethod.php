<?php

namespace App\Enums;

/**
 * Only cash is supported. An online method would be another case here.
 */
enum PaymentMethod: string
{
    case CashOnDelivery = 'cash_on_delivery';
    case CashAtRestaurant = 'cash_at_restaurant';

    /**
     * Get the method guests use for an order type. Checkout has no choice to offer yet.
     */
    public static function for(OrderType $type): self
    {
        return $type === OrderType::Delivery ? self::CashOnDelivery : self::CashAtRestaurant;
    }

    public function label(): string
    {
        return match ($this) {
            self::CashOnDelivery => 'Cash when it arrives',
            self::CashAtRestaurant => 'Cash at the restaurant',
        };
    }
}
