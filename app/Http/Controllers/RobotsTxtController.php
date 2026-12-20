<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

class RobotsTxtController extends Controller
{
    /** @var list<string> */
    private const DISALLOWED_PATHS = [
        '/app',
        '/lts',
        '/platform',
        '/api',
        '/ssb-preview/',
        '/news-preview/',
        '/page-preview/',
        '/gabung-ssb/terkirim',
        '/gabung-ssb/wilayah/',
        '/gabung-ssb/cek-slug',
        '/matches/*/live',
    ];

    public function __invoke(): Response
    {
        $lines = ['User-agent: *'];

        foreach (self::DISALLOWED_PATHS as $path) {
            $lines[] = 'Disallow: ' . $path;
        }

        $lines[] = '';
        $lines[] = 'Sitemap: ' . route('sitemap');

        return response(implode("\n", $lines) . "\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
