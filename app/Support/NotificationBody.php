<?php

namespace App\Support;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

class NotificationBody
{
    /**
     * Turns multi-line plain text into an escaped body that keeps its line breaks in a Filament notification.
     */
    public static function fromText(string $text): Htmlable
    {
        return new HtmlString(nl2br(e($text)));
    }
}
