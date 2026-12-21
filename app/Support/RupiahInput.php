<?php

namespace App\Support;

use Filament\Forms\Components\TextInput;
use Filament\Support\RawJs;

class RupiahInput
{
    /**
     * Whole-Rupiah input shown with a dot as thousands separator (50.000); the stored state stays a plain integer.
     */
    public static function make(string $name): TextInput
    {
        return TextInput::make($name)
            ->prefix('Rp')
            ->mask(RawJs::make(<<<'JS'
                $money($input, ',', '.', 0)
                JS))
            ->stripCharacters('.')
            ->numeric()
            ->integer();
    }
}
