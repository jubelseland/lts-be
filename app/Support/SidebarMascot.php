<?php

namespace App\Support;

final class SidebarMascot
{
    /** @var list<string> */
    private const EXTENSIONS = ['webp'];

    /** @return list<string> */
    public static function files(): array
    {
        $directory = public_path('images/maskot');

        if (! is_dir($directory)) {
            return [];
        }

        $paths = [];

        foreach (scandir($directory) ?: [] as $file) {
            $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

            if (in_array($extension, self::EXTENSIONS, true)) {
                $paths[] = $directory . DIRECTORY_SEPARATOR . $file;
            }
        }

        sort($paths);

        return $paths;
    }

    public static function randomUrl(): ?string
    {
        $files = self::files();

        if ($files === []) {
            return null;
        }

        return asset('images/maskot/' . basename($files[array_rand($files)]));
    }
}
