<?php

namespace App\Services;

use App\Models\Gallery;
use App\Models\Squad;
use App\Models\Tenant;
use App\Models\TenantCmsProfile;
use App\Models\TenantLocation;
use App\Models\Tournament;
use App\Models\TrainingScheduleTemplate;
use App\Support\DocumentStorage;
use App\Support\ImageStorage;
use App\Support\RupiahFormatter;
use App\Support\TenantLogoStorage;
use Illuminate\Support\Facades\Storage;

final class TenantSsbPageData
{
    /** @return array<string, mixed> */
    public function build(Tenant $tenant, ?TenantCmsProfile $profile = null): array
    {
        $location = $tenant->location;
        $address = $location?->address ?? $tenant->main_address ?? $tenant->address;
        $city = $location?->city ?? $tenant->main_city ?? 'Indonesia';
        $province = $location?->province ?? $tenant->main_province ?? 'Indonesia';
        $activeStudents = $tenant->students()
            ->where('registration_status', 'accepted')
            ->where('player_status', 'active')
            ->count();
        $registrationQuota = app(PublicStudentRegistrationQuota::class)->summarize($tenant, $profile);
        $quota = $registrationQuota['total'];
        $quotaApplicants = $registrationQuota['applicants'];
        $quotaRemaining = $registrationQuota['remaining'];
        $quotaPercentage = $quota > 0 ? min(100, (int) round(($quotaApplicants / $quota) * 100)) : 0;
        $deadline = $profile?->registration_deadline;
        $daysUntilDeadline = $profile?->daysUntilDeadline($tenant);
        $registrationIsOpen = (bool) $profile?->isRegistrationWindowOpen($tenant)
            && ! $registrationQuota['is_full'];
        $reviewSummary = $tenant->reviews()
            ->selectRaw('COUNT(*) AS review_count, AVG(rating) AS average_rating')
            ->first();
        $reviewCount = (int) ($reviewSummary?->review_count ?? 0);
        $reviewAverage = $reviewSummary?->average_rating === null
            ? null
            : round((float) $reviewSummary->average_rating, 1);
        $reviews = $tenant->reviews()
            ->latest()
            ->limit(5)
            ->get(['id', 'name', 'rating', 'comment', 'created_at']);

        return [
            'slug' => $tenant->slug,
            'portal_url' => route('ssb.detail', ['slug' => $tenant->slug]),
            'name' => $tenant->name,
            'short_name' => $tenant->short_name ?: $tenant->name,
            'tagline' => $tenant->official_nickname ?: 'Pembinaan sepak bola usia dini',
            'badge' => 'TERSEDIA',
            'verified' => (bool) $tenant->is_verified,
            'city' => $city,
            'province' => $province,
            'full_address' => $address ?: 'Informasi lokasi belum tersedia',
            'rating' => $reviewAverage === null ? '—' : number_format($reviewAverage, 1, '.', ','),
            'reviews_count' => $reviewCount > 0 ? number_format($reviewCount, 0, ',', '.') . ' ulasan' : 'Belum ada ulasan',
            'review_average' => $reviewAverage,
            'review_count' => $reviewCount,
            'reviews' => $reviews,
            'active_students' => number_format($activeStudents, 0, ',', '.') . ' Siswa Aktif',
            'hero_stadium_image' => $profile?->homebase_image_path
                ? ImageStorage::publicUrl($profile->homebase_image_path)
                : asset('images/lts/lapangan-1.jpeg'),
            'logo' => TenantLogoStorage::url($tenant->logo_path) ?: asset('images/landing/bb-logo.png'),
            'has_location_point' => $this->hasLocationPoint($location),
            'has_address' => filled($address),
            'google_maps_embed_url' => $this->mapsEmbedUrl($location, $address),
            'google_maps_link' => $this->mapsLink($location, $address),
            'description' => $tenant->description ?: 'Informasi program pembinaan tersedia melalui akademi.',
            'vision' => $profile?->vision ?? '',
            'missions' => collect($profile?->missions ?? [])->pluck('text')->filter()->values()->all(),
            'curriculum' => $profile?->curriculum ?? '',
            'curriculum_description' => $profile?->curriculum_description ?? '',
            'coach_count' => $this->coachCount($tenant),
            'facilities' => collect($profile?->facilities ?? [])
                ->filter(fn (mixed $facility): bool => is_array($facility) && filled($facility['name'] ?? null))
                ->map(fn (array $facility): array => ['name' => $facility['name'], 'desc' => $facility['desc'] ?? ''])
                ->values()
                ->all(),
            'registration' => [
                'status' => $registrationQuota['is_full']
                    ? 'Kuota pendaftaran penuh'
                    : ($registrationIsOpen ? ($profile->registration_label ?: 'Pendaftaran Dibuka') : 'Pendaftaran Ditutup'),
                'is_open' => $registrationIsOpen,
                'quota_total' => $quota ?? 0,
                'quota_filled' => $quotaApplicants,
                'quota_available' => $quotaRemaining !== null ? 'Sisa ' . $quotaRemaining . ' Slot' : 'Kuota belum ditentukan',
                'quota_percentage' => $quotaPercentage,
                'deadline_date' => $deadline?->locale('id')->translatedFormat('d F Y') ?? 'Belum ditentukan',
                'deadline_badge' => match (true) {
                    $daysUntilDeadline === null || $daysUntilDeadline < 0 => 'Informasi pendaftaran',
                    $daysUntilDeadline === 0 => 'Hari Terakhir',
                    default => $daysUntilDeadline . ' Hari Lagi',
                },
                'age_groups' => $profile?->registration_age_groups ?: $this->ageGroups($tenant),
                'note' => $profile?->registration_note ?? '',
                'cta_title' => $profile?->registration_cta_title ?? '',
                'cta_description' => $profile?->registration_cta_description ?? '',
            ],
            'official_leagues' => $this->tournaments($tenant),
            'homebase_name' => $location?->name ?: $tenant->name,
            'homebase_address' => $address ?: 'Informasi lokasi belum tersedia',
            'schedules' => $this->schedules($tenant),
            'pricing' => [
                'registration_fee' => $this->money($profile?->registration_fee),
                'registration_fee_title' => $profile?->registration_fee_title ?: 'Uang Pangkal & Registrasi',
                'registration_fee_description' => $profile?->registration_fee_description ?: 'Sudah termasuk seluruh perlengkapan awal siswa.',
                'registration_period' => $profile?->registration_fee_period ?? '',
                'registration_includes' => collect($profile?->registration_includes ?? [])->pluck('text')->filter()->values()->all(),
                'monthly_tuition' => $this->money($profile?->monthly_tuition),
                'monthly_tuition_title' => $profile?->monthly_tuition_title ?: 'Iuran SPP Bulanan',
                'monthly_tuition_description' => $profile?->monthly_tuition_description ?: 'Biaya pelatihan dan operasional akademi.',
                'tuition_period' => $profile?->tuition_period ?? '',
                'tuition_includes' => collect($profile?->tuition_includes ?? [])->pluck('text')->filter()->values()->all(),
                'payment_methods' => collect($profile?->payment_methods ?? [])->pluck('text')->filter()->values()->all(),
            ],
            'gallery' => $this->gallery($tenant),
            'documents' => $this->documents($profile),
        ];
    }

    private function coachCount(Tenant $tenant): int
    {
        return $tenant->employees()
            ->where('is_active', true)
            ->whereHas('coachProfile')
            ->count();
    }

    /** @return array<int, array{name: string, organizer: string, status: string, badge: string}> */
    private function tournaments(Tenant $tenant): array
    {
        return Tournament::query()
            ->where('tenant_id', $tenant->getKey())
            ->whereIn('status', ['planned', 'ongoing', 'completed'])
            ->with('ageClass')
            ->orderByDesc('start_date')
            ->limit(3)
            ->get()
            ->map(fn (Tournament $tournament): array => [
                'name' => $tournament->name,
                'organizer' => $tournament->location ?: 'Informasi penyelenggara belum tersedia',
                'status' => match ($tournament->status) {
                    'planned' => 'Direncanakan',
                    'ongoing' => 'Berlangsung',
                    'completed' => 'Selesai',
                    default => ucfirst((string) $tournament->status),
                },
                'badge' => 'Turnamen',
            ])
            ->all();
    }

    /** @return array<int, array{category: string, days: string, time: string, focus: string}> */
    private function schedules(Tenant $tenant): array
    {
        return TrainingScheduleTemplate::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('is_active', true)
            ->whereNotNull('squad_id')
            ->with('squad.ageClass')
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->limit(8)
            ->get()
            ->map(fn (TrainingScheduleTemplate $schedule): array => [
                'category' => $schedule->squad?->ageClass?->name ?: $schedule->squad?->name ?: 'Kelompok latihan',
                'days' => $this->dayName((int) $schedule->day_of_week),
                'time' => substr((string) $schedule->start_time, 0, 5) . ' - ' . substr((string) $schedule->end_time, 0, 5) . ' WIB',
                'focus' => $schedule->training_focus_id ?: $schedule->translated('training_focus', 'en') ?: 'Sesi latihan reguler',
            ])
            ->all();
    }

    /** @return array<int, array{id: string, title: string, category: string, src: string, caption: string}> */
    private function gallery(Tenant $tenant): array
    {
        return Gallery::query()
            ->where('tenant_id', $tenant->getKey())
            ->visible()
            ->with('items.media')
            ->orderByDesc('published_at')
            ->get()
            ->flatMap(fn (Gallery $gallery) => $gallery->items->map(fn ($item): array => [
                'id' => (string) $item->getKey(),
                'title' => $item->alt_text ?: $gallery->title,
                'category' => $gallery->title,
                'src' => $item->getFirstMediaUrl('image'),
                'caption' => $item->caption ?: $gallery->description ?: '',
            ]))
            ->filter(fn (array $item): bool => filled($item['src']))
            ->values()
            ->all();
    }

    /** @return array<int, array{title: string, type: string, size: string, desc: string, filename: string, url: string|null}> */
    private function documents(?TenantCmsProfile $profile): array
    {
        return collect($profile?->documents ?? [])
            ->filter(fn (array $document): bool => filled($document['title'] ?? null) && filled($document['file_path'] ?? null))
            ->map(function (array $document): array {
                $path = (string) $document['file_path'];
                $size = Storage::disk('s3')->exists($path) ? Storage::disk('s3')->size($path) : null;
                $extension = strtoupper(pathinfo($path, PATHINFO_EXTENSION));

                return [
                    'title' => (string) $document['title'],
                    'type' => $extension ?: 'FILE',
                    'size' => $size ? $this->fileSize($size) : '—',
                    'desc' => (string) ($document['description'] ?? ''),
                    'filename' => basename($path),
                    'url' => DocumentStorage::temporaryUrl($path, (string) $document['title']),
                ];
            })
            ->values()
            ->all();
    }

    private function ageGroups(Tenant $tenant): string
    {
        return Squad::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('is_active', true)
            ->whereHas('memberships', fn ($query) => $query->where('status', 'active'))
            ->with('ageClass')
            ->get()
            ->pluck('ageClass.name')
            ->filter()
            ->unique()
            ->implode(', ') ?: 'Informasi kelompok usia belum tersedia';
    }

    private function mapsLink(?TenantLocation $location, ?string $address): string
    {
        if ($location?->maps_latitude !== null && $location?->maps_longitude !== null) {
            return 'https://www.google.com/maps/search/?api=1&query=' . $location->maps_latitude . ',' . $location->maps_longitude;
        }

        return $address ? 'https://maps.google.com/?q=' . urlencode($address) : 'https://maps.google.com';
    }

    private function hasLocationPoint(?TenantLocation $location): bool
    {
        return filled($location?->maps_embed_url)
            || ($location?->maps_latitude !== null && $location?->maps_longitude !== null);
    }

    private function mapsEmbedUrl(?TenantLocation $location, ?string $address): string
    {
        if (filled($location?->maps_embed_url)) {
            return $location->maps_embed_url;
        }

        if ($location?->maps_latitude !== null && $location?->maps_longitude !== null) {
            return "https://maps.google.com/maps?q={$location->maps_latitude},{$location->maps_longitude}&z=16&output=embed";
        }

        return 'https://maps.google.com/maps?q=' . urlencode($address ?: 'Indonesia') . '&t=&z=15&ie=UTF8&iwloc=&output=embed';
    }

    private function dayName(int $day): string
    {
        return [
            0 => 'Minggu', 1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu',
            4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu',
        ][$day] ?? 'Jadwal';
    }

    private function money(?int $amount): string
    {
        return $amount === null ? 'Hubungi akademi' : RupiahFormatter::format($amount);
    }

    private function fileSize(int $bytes): string
    {
        return $bytes >= 1048576
            ? number_format($bytes / 1048576, 1, ',', '.') . ' MB'
            : number_format(max(1, (int) round($bytes / 1024)), 0, ',', '.') . ' KB';
    }
}
