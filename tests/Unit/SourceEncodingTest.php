<?php

use Symfony\Component\Finder\Finder;

/** UTF-8 text saved again as Windows-1252 turns "—" into "â€”" and shows up garbled to users. */
it('keeps user-facing source free of double-encoded UTF-8', function (): void {
    $root = dirname(__DIR__, 2);
    $garbled = [];

    foreach (Finder::create()->files()->in([$root . '/app', $root . '/resources/views'])->name(['*.php']) as $file) {
        if (str_contains($file->getContents(), "\u{00E2}\u{20AC}")) {
            $garbled[] = $file->getRelativePathname();
        }
    }

    expect($garbled)->toBe([]);
});
