<?php

namespace App\Support;

use Filament\Forms\Components\RichEditor\RichContentRenderer;

class CmsRichContentRenderer extends RichContentRenderer
{
    public function getFileAttachmentUrl(mixed $file): ?string
    {
        return RichEditorStorage::url($file, 'rich-editor');
    }
}
