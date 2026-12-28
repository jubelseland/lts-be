<?php

namespace App\Enums;

enum MarketplaceSizeScheme: string
{
    case Apparel = 'apparel';
    case Shoe = 'shoe';
    case Ball = 'ball';
    case Accessory = 'accessory';
    case OneSize = 'one_size';

    public const ALL_SIZE = 'ALL_SIZE';

    public const UNLISTED_SORT_ORDER = 1000;

    /** @return list<string> */
    public function sizes(): array
    {
        return match ($this) {
            self::Apparel => ['XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL', self::ALL_SIZE],
            self::Shoe => array_map(static fn (int $size): string => (string) $size, range(28, 46)),
            self::Ball => ['3', '4', '5'],
            self::Accessory => ['S', 'M', 'L', 'XL', self::ALL_SIZE],
            self::OneSize => [self::ALL_SIZE],
        };
    }

    /** @return array<string, string> */
    public function options(): array
    {
        $options = [];

        foreach ($this->sizes() as $size) {
            $options[$size] = $this->label($size);
        }

        return $options;
    }

    public function allows(string $size): bool
    {
        return in_array($size, $this->sizes(), true);
    }

    public function sortOrder(string $size): int
    {
        $index = array_search($size, $this->sizes(), true);

        return $index === false ? self::UNLISTED_SORT_ORDER : $index + 1;
    }

    public function label(string $size): string
    {
        return match (true) {
            $size === self::ALL_SIZE => 'All Size',
            $this === self::Ball && $this->allows($size) => 'Size ' . $size,
            default => $size,
        };
    }

    public function heading(): string
    {
        return match ($this) {
            self::Apparel => 'Ukuran baju',
            self::Shoe => 'Ukuran sepatu (EU)',
            self::Ball => 'Ukuran bola',
            self::Accessory => 'Ukuran aksesori',
            self::OneSize => 'Ukuran merchandise',
        };
    }

    public function selectionHelperText(): string
    {
        return match ($this) {
            self::Apparel => 'Centang ukuran yang tersedia. Pilih All Size jika produk tidak membedakan ukuran.',
            self::Shoe => 'Centang nomor sepatu yang tersedia. Gunakan "Pilih semua", lalu hilangkan centang nomor yang tidak ada.',
            self::Ball => 'Size 3 untuk usia di bawah 8 tahun, Size 4 untuk 8–12 tahun, Size 5 untuk 12 tahun ke atas.',
            self::Accessory => 'Centang ukuran yang tersedia. Pilih All Size jika aksesori tidak membedakan ukuran.',
            self::OneSize => 'Merchandise memakai All Size dan sudah tercentang otomatis. Cukup isi stoknya.',
        };
    }

    public function isSingleSize(): bool
    {
        return $this === self::OneSize;
    }

    public static function forCategoryCode(?string $code): self
    {
        return MarketplaceCategoryType::tryFrom((string) $code)?->sizeScheme() ?? self::Apparel;
    }

    public static function displayLabel(?string $size, ?self $scheme = null): string
    {
        if (blank($size)) {
            return '-';
        }

        return ($scheme ?? self::Apparel)->label((string) $size);
    }
}
