<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Throwable;

class LocalTenantDomainRegistrar
{
    public function __construct(private readonly TenantSubdomainRegistry $subdomains) {}

    public function isEnabled(): bool
    {
        return (bool) config('tenancy.local_herd_sync', false)
            && app()->environment('local')
            && ! app()->runningUnitTests();
    }

    public function fullHost(string $subdomain): string
    {
        $normalized = $this->subdomains->normalize($subdomain);

        return $normalized . '.' . $this->baseDomain();
    }

    public function siteName(string $subdomain): string
    {
        $normalized = $this->subdomains->normalize($subdomain);
        $siteBase = preg_replace('/\.test$/i', '', $this->baseDomain()) ?: $this->baseDomain();

        return $normalized . '.' . $siteBase;
    }

    /** @phpstan-impure */
    public function resolvesLocally(string $subdomain): bool
    {
        $host = $this->fullHost($subdomain);

        if ($this->hostsFileContains($host)) {
            return true;
        }

        return $this->hasWildcardDns();
    }

    /**
     * @return array{registered: bool, host: string, site: string, status: string, message: string}
     */
    public function register(string $subdomain): array
    {
        $normalized = $this->subdomains->normalize($subdomain);
        $host = $this->fullHost($normalized);
        $site = $this->siteName($normalized);

        if (! $this->subdomains->isValid($normalized)) {
            return [
                'registered' => false,
                'host' => $host,
                'site' => $site,
                'status' => 'invalid_subdomain',
                'message' => "Subdomain [{$normalized}] tidak valid untuk registrasi lokal.",
            ];
        }

        if (! $this->isEnabled()) {
            return [
                'registered' => false,
                'host' => $host,
                'site' => $site,
                'status' => 'skipped',
                'message' => 'Sinkronisasi domain lokal Herd tidak aktif pada environment ini.',
            ];
        }

        if ($this->resolvesLocally($normalized)) {
            return [
                'registered' => true,
                'host' => $host,
                'site' => $site,
                'status' => 'already_registered',
                'message' => "Subdomain {$host} sudah aktif mengarah ke 127.0.0.1.",
            ];
        }

        try {
            $result = Process::path(base_path())
                ->timeout(15)
                ->run(['herd', 'link', $site, '--no-interaction']);

            $resolves = $this->resolvesLocally($normalized);

            if ($result->successful() && $resolves) {
                return [
                    'registered' => true,
                    'host' => $host,
                    'site' => $site,
                    'status' => 'registered',
                    'message' => "Subdomain {$host} berhasil didaftarkan ke Herd lokal.",
                ];
            }

            $output = trim($result->errorOutput() . "\n" . $result->output());

            Log::warning('Local tenant subdomain was linked in Herd or needs elevated DNS/hosts registration.', [
                'host' => $host,
                'site' => $site,
                'exit_code' => $result->exitCode(),
                'resolves_locally' => $resolves,
                'output' => $output,
            ]);

            return [
                'registered' => false,
                'host' => $host,
                'site' => $site,
                'status' => 'needs_dns_sync',
                'message' => "Site Herd [{$site}] dibuat, namun Windows hosts/wildcard DNS belum memetakan {$host} ke 127.0.0.1.",
            ];
        } catch (Throwable $exception) {
            Log::warning('Failed to invoke Herd CLI for tenant subdomain registration.', [
                'host' => $host,
                'site' => $site,
                'error' => $exception->getMessage(),
            ]);

            return [
                'registered' => false,
                'host' => $host,
                'site' => $site,
                'status' => 'error',
                'message' => "Gagal menjalankan Herd CLI untuk {$host}: {$exception->getMessage()}",
            ];
        }
    }

    /**
     * @return array<int, array{tenant: string, subdomain: string, host: string, registered: bool, status: string, message: string}>
     */
    public function syncAllActive(bool $attemptHerdLink = true): array
    {
        $results = [];

        $tenants = Tenant::query()
            ->where('status', 'active')
            ->whereNotNull('subdomain')
            ->orderBy('name')
            ->get(['id', 'name', 'subdomain']);

        foreach ($tenants as $tenant) {
            $subdomain = (string) $tenant->subdomain;

            if ($attemptHerdLink) {
                $registration = $this->register($subdomain);
                $results[] = [
                    'tenant' => $tenant->name,
                    'subdomain' => $subdomain,
                    'host' => $registration['host'],
                    'registered' => $registration['registered'],
                    'status' => $registration['status'],
                    'message' => $registration['message'],
                ];

                continue;
            }

            $resolves = $this->resolvesLocally($subdomain);
            $results[] = [
                'tenant' => $tenant->name,
                'subdomain' => $subdomain,
                'host' => $this->fullHost($subdomain),
                'registered' => $resolves,
                'status' => $resolves ? 'already_registered' : 'needs_dns_sync',
                'message' => $resolves ? 'Sudah resolve ke 127.0.0.1' : 'Belum terdaftar di hosts / wildcard DNS lokal',
            ];
        }

        return $results;
    }

    /**
     * @return list<string>
     */
    public function missingLocalHosts(): array
    {
        $missing = [];

        $subdomains = Tenant::query()
            ->where('status', 'active')
            ->whereNotNull('subdomain')
            ->orderBy('name')
            ->pluck('subdomain');

        foreach ($subdomains as $subdomain) {
            $normalized = $this->subdomains->normalize((string) $subdomain);

            if (! $this->subdomains->isValid($normalized)) {
                continue;
            }

            if (! $this->resolvesLocally($normalized)) {
                $missing[] = $this->fullHost($normalized);
            }
        }

        return array_values(array_unique($missing));
    }

    private function baseDomain(): string
    {
        return Str::lower(trim((string) config('tenancy.base_domain', 'localhost')));
    }

    private function hasWildcardDns(): bool
    {
        $baseDomain = $this->baseDomain();

        return (bool) Cache::remember(
            "tenancy:local-wildcard-dns:{$baseDomain}",
            now()->addMinutes(5),
            static function () use ($baseDomain): bool {
                $probeHost = "__wildcard-probe.{$baseDomain}";
                $resolved = gethostbyname($probeHost);

                return $resolved !== $probeHost && in_array($resolved, ['127.0.0.1', '::1'], true);
            },
        );
    }

    private function hostsFileContains(string $host): bool
    {
        $hostsPath = PHP_OS_FAMILY === 'Windows'
            ? 'C:\\Windows\\System32\\drivers\\etc\\hosts'
            : '/etc/hosts';

        if (! is_file($hostsPath) || ! is_readable($hostsPath)) {
            return false;
        }

        $contents = @file_get_contents($hostsPath);

        if (! is_string($contents) || $contents === '') {
            return false;
        }

        $pattern = '/^\s*(?:127\.0\.0\.1|::1)\s+.*\b' . preg_quote($host, '/') . '\b/mi';

        return preg_match($pattern, $contents) === 1;
    }
}
