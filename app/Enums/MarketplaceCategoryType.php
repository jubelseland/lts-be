<?php

namespace App\Enums;

enum MarketplaceCategoryType: string
{
    case Jersey = 'jersey';
    case Kaos = 'kaos';
    case Celana = 'celana';
    case JaketTraining = 'jaket_training';
    case Sepatu = 'sepatu';
    case Bola = 'bola';
    case Aksesori = 'aksesori';
    case Merchandise = 'merchandise';

    /** @return array{id: string, en: string} */
    public function name(): array
    {
        return match ($this) {
            self::Jersey => ['id' => 'Jersey', 'en' => 'Jersey'],
            self::Kaos => ['id' => 'Kaos & T-shirt', 'en' => 'T-shirts'],
            self::Celana => ['id' => 'Celana', 'en' => 'Shorts'],
            self::JaketTraining => ['id' => 'Jaket & Training', 'en' => 'Jackets & Training Wear'],
            self::Sepatu => ['id' => 'Sepatu', 'en' => 'Football Shoes'],
            self::Bola => ['id' => 'Bola', 'en' => 'Football'],
            self::Aksesori => ['id' => 'Aksesori', 'en' => 'Accessories'],
            self::Merchandise => ['id' => 'Merchandise Akademi', 'en' => 'Akademi Merchandise'],
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Jersey, self::Kaos => 'fa-solid fa-shirt',
            self::Celana => 'fa-solid fa-person-running',
            self::JaketTraining => 'fa-solid fa-vest',
            self::Sepatu => 'fa-solid fa-shoe-prints',
            self::Bola => 'fa-solid fa-futbol',
            self::Aksesori => 'fa-solid fa-bag-shopping',
            self::Merchandise => 'fa-solid fa-gift',
        };
    }

    public function sizeScheme(): MarketplaceSizeScheme
    {
        return match ($this) {
            self::Jersey, self::Kaos, self::Celana, self::JaketTraining => MarketplaceSizeScheme::Apparel,
            self::Sepatu => MarketplaceSizeScheme::Shoe,
            self::Bola => MarketplaceSizeScheme::Ball,
            self::Aksesori => MarketplaceSizeScheme::Accessory,
            self::Merchandise => MarketplaceSizeScheme::OneSize,
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $category) {
            $options[$category->value] = $category->name()['id'];
        }

        return $options;
    }

    public static function fromLegacyName(?string $name): ?self
    {
        $normalizedName = mb_strtolower(trim((string) $name));

        return match (true) {
            str_contains($normalizedName, 'jersey') => self::Jersey,
            str_contains($normalizedName, 'kaos'), str_contains($normalizedName, 't-shirt'), str_contains($normalizedName, 'tshirt'), str_contains($normalizedName, 'baju') => self::Kaos,
            str_contains($normalizedName, 'celana') => self::Celana,
            str_contains($normalizedName, 'jaket'), str_contains($normalizedName, 'training') => self::JaketTraining,
            str_contains($normalizedName, 'sepatu') => self::Sepatu,
            str_contains($normalizedName, 'bola') => self::Bola,
            str_contains($normalizedName, 'aksesori'), str_contains($normalizedName, 'accessor'), str_contains($normalizedName, 'perlengkapan'), str_contains($normalizedName, 'equipment') => self::Aksesori,
            str_contains($normalizedName, 'merchandise') => self::Merchandise,
            default => null,
        };
    }
}
