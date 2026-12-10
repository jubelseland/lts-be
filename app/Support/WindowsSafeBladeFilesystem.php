<?php

namespace App\Support;

use Illuminate\Filesystem\Filesystem;

class WindowsSafeBladeFilesystem extends Filesystem
{
    public function replace($path, $content, $mode = null)
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return parent::replace($path, $content, $mode);
        }

        clearstatcache(true, $path);

        $path = realpath($path) ?: $path;
        $tempPath = tempnam(dirname($path), basename($path));

        if (! is_null($mode)) {
            @chmod($tempPath, $mode);
        } else {
            @chmod($tempPath, 0777 - umask());
        }

        file_put_contents($tempPath, $content);

        if (@rename($tempPath, $path)) {
            return;
        }

        clearstatcache(true, $path);

        if (is_file($path)
            && is_file($tempPath)
            && hash_file('xxh128', $path) === hash('xxh128', $content)) {
            @unlink($tempPath);

            return;
        }

        rename($tempPath, $path);
    }
}
