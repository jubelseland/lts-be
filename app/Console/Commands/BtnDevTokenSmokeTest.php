<?php

namespace App\Console\Commands;

use App\DTOs\BtnSnapTokenResult;
use App\Exceptions\BtnSnapException;
use App\Services\BtnSnapTokenClient;
use Illuminate\Console\Command;

final class BtnDevTokenSmokeTest extends Command
{
    protected $signature = 'btn:dev-token-smoke-test';

    protected $description = 'Meminta token BTN SNAP hanya dari host DEV resmi tanpa menampilkan token';

    public function handle(BtnSnapTokenClient $client): int
    {
        $url = config('btn.base_url');
        $parts = is_string($url) ? parse_url($url) : false;

        if (! is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== 'devapi.btn.co.id'
            || isset($parts['query'])
            || isset($parts['fragment'])
            || (isset($parts['path']) && ! in_array($parts['path'], ['', '/', '/snap/v1'], true))
            || (isset($parts['port']) && $parts['port'] !== 443)
            || isset($parts['user'])
            || isset($parts['pass'])) {
            $this->error('Permintaan ditolak: BTN_BASE_URL bukan host HTTPS DEV BTN yang diizinkan.');

            return self::FAILURE;
        }

        try {
            $result = $client->getAccessToken(forceRefresh: true);
        } catch (BtnSnapException $exception) {
            $this->line('HTTP status: ' . ($exception->httpStatus ?? 'tidak tersedia'));
            $this->line('responseCode: ' . ($exception->responseCode ?? 'tidak tersedia'));
            $this->line('responseMessage: ' . ($exception->responseMessage ?? 'tidak tersedia'));
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->displaySummary($result);

        return self::SUCCESS;
    }

    private function displaySummary(BtnSnapTokenResult $result): void
    {
        $this->line('HTTP status: ' . $result->httpStatus);
        $this->line('responseCode: ' . ($result->responseCode ?? 'tidak tersedia'));
        $this->line('responseMessage: ' . ($result->responseMessage ?? 'tidak tersedia'));
        $this->line('tokenType: ' . $result->tokenType);
        $this->line('expiresIn: ' . $result->expiresIn . ' detik');
        $this->comment('accessToken tidak ditampilkan.');
    }
}
