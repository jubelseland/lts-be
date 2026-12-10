<?php

namespace App\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Illuminate\Database\Eloquent\Model;

class SsbAvatarProvider implements AvatarProvider
{
    public function get(Model $record): string
    {
        $svg = <<<'SVG'
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none">
                <circle cx="12" cy="8" r="3.5" fill="#64748b"/>
                <path d="M5.5 20a6.5 6.5 0 0 1 13 0" fill="#64748b"/>
            </svg>
            SVG;

        return 'data:image/svg+xml,' . rawurlencode($svg);
    }
}
