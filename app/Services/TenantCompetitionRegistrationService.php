<?php

namespace App\Services;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionRoster;
use App\Models\LtsZone;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Support\TenantTimezone;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TenantCompetitionRegistrationService
{
    /**
     * @param  array{competition_id: string, competition_category_id: string, tournament_team_id: string, notes?: ?string}  $data
     */
    public function register(Tenant $tenant, array $data): CompetitionEntry
    {
        if (app(SubscriptionAccess::class)->isLocked($tenant)) {
            throw ValidationException::withMessages(['competition_id' => 'Pendaftaran kompetisi baru ditutup karena langganan SSB ini belum dibayar.']);
        }

        try {
            return DB::transaction(function () use ($tenant, $data): CompetitionEntry {
                $competition = Competition::query()->with('zone.region')->lockForUpdate()->findOrFail($data['competition_id']);
                $category = CompetitionCategory::query()->lockForUpdate()->findOrFail($data['competition_category_id']);
                $team = TournamentTeam::query()->lockForUpdate()
                    ->with(['rosters.student'])
                    ->where('tenant_id', $tenant->getKey())
                    ->findOrFail($data['tournament_team_id']);

                if ($competition->status !== CompetitionStatus::Registration) {
                    throw ValidationException::withMessages(['competition_id' => 'Kompetisi ini belum membuka pendaftaran.']);
                }

                if (! $tenant->isEligibleForCompetition($competition)) {
                    $zone = $tenant->resolvedZone();

                    throw ValidationException::withMessages([
                        'competition_id' => $zone instanceof LtsZone
                            ? 'Kompetisi ini hanya terbuka untuk zona wilayah ' . ($competition->zone?->name ?? 'yang ditentukan') . ' dan tidak sesuai dengan wilayah SSB Anda.'
                            : 'Lengkapi alamat wilayah pada Profil Akademi agar zona kompetisi SSB tersinkronisasi sebelum mendaftar kompetisi berbasis zona.',
                    ]);
                }

                if ((string) $category->competition_id !== (string) $competition->getKey() || ! $category->is_active) {
                    throw ValidationException::withMessages(['competition_category_id' => 'Kategori tidak tersedia pada kompetisi yang dipilih.']);
                }

                if ($category->bracket()->exists()) {
                    throw ValidationException::withMessages(['competition_category_id' => 'Pendaftaran kelompok usia ini telah ditutup karena bagan kompetisi sudah dibuat.']);
                }

                $existingEntry = CompetitionEntry::query()
                    ->where('competition_category_id', $category->getKey())
                    ->where('tenant_id', $tenant->getKey())
                    ->whereNotIn('status', [
                        CompetitionEntryStatus::Rejected->value,
                        CompetitionEntryStatus::Withdrawn->value,
                    ])
                    ->lockForUpdate()
                    ->first();

                if ($existingEntry !== null && $existingEntry->status !== CompetitionEntryStatus::Draft) {
                    throw ValidationException::withMessages([
                        'competition_category_id' => 'SSB ini sudah terdaftar pada kategori tersebut dengan status ' . $existingEntry->status->getLabel() . '.',
                    ]);
                }

                app(CompetitionCategoryEntryCapacity::class)->assertSsbCanBeAssigned(
                    $category,
                    (string) $tenant->getKey(),
                    $existingEntry,
                );

                $this->ensureEligibleRoster($competition, $category, $team);

                $entry = $existingEntry ?? new CompetitionEntry;
                $entry->fill([
                    'competition_category_id' => $category->getKey(),
                    'tenant_id' => $tenant->getKey(),
                    'tournament_team_id' => $team->getKey(),
                    'display_name' => $team->name,
                    'admin_notes' => filled($data['notes'] ?? null) ? $data['notes'] : $entry->admin_notes,
                ]);
                $entry->save();

                $entry->status = CompetitionEntryStatus::Submitted;
                $entry->submitted_at = now();
                $entry->authorizeLifecycleTransition();
                $entry->save();

                foreach ($team->rosters as $teamRoster) {
                    $student = $teamRoster->student;

                    if (! $student instanceof Student || (string) $student->tenant_id !== (string) $tenant->getKey()) {
                        continue;
                    }

                    CompetitionRoster::query()->firstOrCreate(
                        ['competition_entry_id' => $entry->getKey(), 'student_id' => $student->getKey()],
                        ['jersey_number' => is_numeric($teamRoster->jersey_number) ? (int) $teamRoster->jersey_number : null],
                    );
                }

                if (($category->registration_fee ?? 0) > 0 && ! $entry->invoice()->exists()) {
                    $this->createInvoice($entry, (int) $category->registration_fee);
                }

                app(LtsWorkflowNotificationService::class)->entrySubmitted((string) $entry->getKey());

                return $entry->refresh();
            });
        } catch (QueryException $exception) {
            if (str_contains($exception->getMessage(), 'competition_entries_one_active_team')) {
                throw ValidationException::withMessages(['tournament_team_id' => 'Tim ini sudah terdaftar pada kategori kompetisi tersebut.']);
            }

            throw $exception;
        }
    }

    private function ensureEligibleRoster(Competition $competition, CompetitionCategory $category, TournamentTeam $team): void
    {
        $ageClass = $team->resolvedAgeClass();

        if ($ageClass === null) {
            throw ValidationException::withMessages(['tournament_team_id' => 'Pilih kelompok usia tim sebelum mendaftarkan tim.']);
        }

        $category->loadMissing('ageGroup');

        if (! $category->ageGroup?->is_active || $ageClass->age !== $category->ageGroup?->age) {
            throw ValidationException::withMessages(['competition_category_id' => 'Usia tim SSB harus sama dengan kelompok usia kompetisi yang aktif.']);
        }

        $rosters = $team->rosters;

        if ($rosters->isEmpty()) {
            throw ValidationException::withMessages(['tournament_team_id' => 'Tambahkan pemain ke tim ini sebelum mendaftar.']);
        }

        if ($category->max_roster_size !== null && $rosters->count() > $category->max_roster_size) {
            throw ValidationException::withMessages(['tournament_team_id' => 'Jumlah pemain pada tim ini melebihi batas kategori.']);
        }

        $team->loadMissing('tenant.settings', 'squad');
        $today = TenantTimezone::todayForTenant($team->tenant instanceof Tenant ? $team->tenant : null);
        $referenceDate = $competition->starts_on?->toDateString() ?? $today->toDateString();
        $issues = app(TournamentTeamReadiness::class)->issues($team, $today, $referenceDate);
        $problems = [];

        foreach ($rosters as $roster) {
            $issue = $issues[(string) $roster->getKey()] ?? null;

            if ($issue === null) {
                continue;
            }

            $name = $roster->student?->name;
            $problems[] = $name !== null ? "{$name}: {$issue}" : $issue;
        }

        if ($problems !== []) {
            $count = count($problems);
            $lines = implode("\n", array_map(fn (string $problem): string => '• ' . $problem, $problems));

            throw ValidationException::withMessages([
                'tournament_team_id' => "Daftar pemain tim \"{$team->name}\" belum memenuhi syarat. Perbaiki {$count} data berikut di menu Tim Kompetisi (daftar pemain) atau Siswa/Skuad:\n{$lines}",
            ]);
        }
    }

    private function createInvoice(CompetitionEntry $entry, int $amount): void
    {
        $issuedAt = now();

        CompetitionInvoice::query()->create([
            'competition_entry_id' => $entry->getKey(),
            'invoice_number' => CompetitionInvoice::generateInvoiceNumber($issuedAt),
            'amount' => $amount,
            'issued_at' => $issuedAt,
            'due_at' => $issuedAt->copy()->addDays(14),
            'notes' => 'Tagihan otomatis pendaftaran kompetisi.',
        ]);
    }
}
