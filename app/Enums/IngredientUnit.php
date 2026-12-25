<?php

namespace App\Enums;

/**
 * The smallest unit stock is counted in, so quantities stay whole numbers.
 */
enum IngredientUnit: string
{
    case Gram = 'g';
    case Millilitre = 'ml';
    case Piece = 'piece';

    public function label(): string
    {
        return match ($this) {
            self::Gram => 'Grams',
            self::Millilitre => 'Millilitres',
            self::Piece => 'Pieces',
        };
    }

    /**
     * Get how many units a price is quoted for: a kilogram, a litre or one piece.
     */
    public function priceBasis(): int
    {
        return $this === self::Piece ? 1 : 1000;
    }

    public function priceLabel(): string
    {
        return match ($this) {
            self::Gram => 'per kg',
            self::Millilitre => 'per litre',
            self::Piece => 'per piece',
        };
    }

    /**
     * Write a quantity for people, such as "1.25 kg", without floats.
     */
    public function format(int $quantity): string
    {
        if ($this === self::Piece || abs($quantity) < 1000) {
            return number_format($quantity).match ($this) {
                self::Gram => ' g',
                self::Millilitre => ' ml',
                self::Piece => abs($quantity) === 1 ? ' piece' : ' pieces',
            };
        }

        $fraction = rtrim(str_pad((string) (abs($quantity) % 1000), 3, '0', STR_PAD_LEFT), '0');

        return ($quantity < 0 ? '-' : '').number_format(intdiv(abs($quantity), 1000)).($fraction === '' ? '' : ".{$fraction}")
            .($this === self::Gram ? ' kg' : ' litres');
    }
}
