<?php

namespace App\Support;

final class RichDocumentText
{
    /** @param array<string, mixed>|null $document */
    public static function has(?array $document): bool
    {
        if ($document === null) {
            return false;
        }

        $text = '';
        $pending = [$document];

        while ($pending !== []) {
            $node = array_pop($pending);

            if (is_string($node['text'] ?? null)) {
                $text .= $node['text'];
            }

            foreach (($node['content'] ?? []) as $child) {
                if (is_array($child)) {
                    $pending[] = $child;
                }
            }
        }

        return filled(trim($text));
    }
}
