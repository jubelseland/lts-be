<?php

namespace App\Support;

use Illuminate\Contracts\Support\Htmlable;

class CmsContentRenderer
{
    /** @param array<string, mixed>|null $document */
    public function render(?array $document): Htmlable
    {
        return CmsRichContentRenderer::make($document);
    }
}
