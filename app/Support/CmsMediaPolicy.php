<?php

namespace App\Support;

class CmsMediaPolicy
{
    public const MAX_SIZE_KB = 5120;

    /** @var list<string> */
    public const MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public const STORAGE_DISK = 's3';
}
