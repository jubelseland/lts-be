<?php

namespace App\Services;

use App\Enums\CompetitionBracketStatus;
use App\Enums\CompetitionCategoryFormat;
use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionPaymentStatus;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionBracketTie;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionMatch;
use App\Models\CompetitionPayment;
use App\Models\LtsUser;
use App\Models\LtsZone;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompetitionEntryLifecycleService
{
    public function createTeamDraft(
        Competition $competition,
        CompetitionCategory $category,
        TournamentTeam $team,
        ?string $adminNotes = null,
    ): CompetitionEntry {
        return $this->withDuplicateTranslation(fn (): CompetitionEntry => DB::transaction(function () use ($competition, $category, $team, $adminNotes): CompetitionEntry {
            $lockedCompetition = Competition::query()->lockForUpdate()->whereKey((string) $competition->getKey())->firstOrFail();
            $lockedCategory = CompetitionCategory::query()->lockForUpdate()->whereKey((string) $category->getKey())->firstOrFail();
            $lockedTeam = TournamentTeam::query()->lockForUpdate()->whereKey((string) $team->getKey())->firstOrFail();

            $this->ensureCompetitionAcceptsDrafts($lockedCompetition);
            $this->ensureCategoryBelongsToCompetition($lockedCategory, $lockedCompetition);
            $this->ensureCategoryAcceptsEntries($lockedCategory);
            $this->ensureTenantEligibleForZone($lockedCompetition, (string) $lockedTeam->tenant_id);
            $this->ensureTeamAgeMatchesCategory($lockedCategory, $lockedTeam);
            app(CompetitionCategoryEntryCapacity::class)->assertSsbCanBeAssigned(
                $lockedCategory,
                (string) $lockedTeam->tenant_id,
            );

            $entry = new CompetitionEntry([
                'competition_category_id' => $lockedCategory->getKey(),
                'tenant_id' => $lockedTeam->tenant_id,
                'tournament_team_id' => $lockedTeam->getKey(),
                'display_name' => $lockedTeam->name,
                'admin_notes' => $adminNotes,
            ]);

            $this->ensureNoActiveDuplicate($entry);
            $entry->save();

            return $entry;
        }));
    }

    public function updateTeamDraft(
        CompetitionEntry $entry,
        Competition $competition,
        CompetitionCategory $category,
        TournamentTeam $team,
        ?string $adminNotes = null,
    ): CompetitionEntry {
        return $this->withDuplicateTranslation(fn (): CompetitionEntry => DB::transaction(function () use ($entry, $competition, $category, $team, $adminNotes): CompetitionEntry {
            $lockedEntry = $this->lockEntry($entry);
            $lockedCompetition = Competition::query()->lockForUpdate()->whereKey((string) $competition->getKey())->firstOrFail();
            $lockedCategory = CompetitionCategory::query()->lockForUpdate()->whereKey((string) $category->getKey())->firstOrFail();
            $lockedTeam = TournamentTeam::query()->lockForUpdate()->whereKey((string) $team->getKey())->firstOrFail();

            $this->ensureStatus($lockedEntry, CompetitionEntryStatus::Draft);
            $this->ensureCompetitionAcceptsDrafts($lockedCompetition);
            $this->ensureCategoryBelongsToCompetition($lockedCategory, $lockedCompetition);
            $this->ensureCategoryAcceptsEntries($lockedCategory);
            $this->ensureTenantEligibleForZone($lockedCompetition, (string) $lockedTeam->tenant_id);
            $this->ensureTeamAgeMatchesCategory($lockedCategory, $lockedTeam);
            app(CompetitionCategoryEntryCapacity::class)->assertSsbCanBeAssigned(
                $lockedCategory,
                (string) $lockedTeam->tenant_id,
                $lockedEntry,
            );

            $lockedEntry->fill([
                'competition_category_id' => $lockedCategory->getKey(),
                'tenant_id' => $lockedTeam->tenant_id,
                'tournament_team_id' => $lockedTeam->getKey(),
                'display_name' => $lockedTeam->name,
                'admin_notes' => $adminNotes,
            ]);

            $this->ensureNoActiveDuplicate($lockedEntry);
            $lockedEntry->save();

            return $lockedEntry;
        }));
    }

    public function submit(CompetitionEntry $entry, ?LtsUser $actor = null): CompetitionEntry
    {
        return $this->withDuplicateTranslation(fn (): CompetitionEntry => DB::transaction(function () use ($entry, $actor): CompetitionEntry {
            $lockedEntry = $this->lockEntry($entry);
            $competition = $this->lockCompetitionFor($lockedEntry);

            $this->ensureStatus($lockedEntry, CompetitionEntryStatus::Draft);
            $this->ensureRegistrationPhase($competition);
            $this->ensureCategoryAcceptsEntries($lockedEntry->category);
            $this->ensureActiveMasterRecords($lockedEntry);
            $this->ensureNoActiveDuplicate($lockedEntry);

            $lockedEntry->status = CompetitionEntryStatus::Submitted;
            $lockedEntry->authorizeLifecycleTransition();
            $lockedEntry->submitted_at = now();
            $lockedEntry->save();

            app(LtsWorkflowNotificationService::class)->entrySubmitted((string) $lockedEntry->getKey(), $actor);

            return $lockedEntry;
        }));
    }

    public function startReview(CompetitionEntry $entry): CompetitionEntry
    {
        return DB::transaction(function () use ($entry): CompetitionEntry {
            $lockedEntry = $this->lockEntry($entry);
            $competition = $this->lockCompetitionFor($lockedEntry);

            $this->ensureStatus($lockedEntry, CompetitionEntryStatus::Submitted);
            $this->ensureRegistrationPhase($competition);

            $lockedEntry->status = CompetitionEntryStatus::UnderReview;
            $lockedEntry->authorizeLifecycleTransition();
            $lockedEntry->review_started_at = now();
            $lockedEntry->save();

            return $lockedEntry;
        });
    }

    public function approve(CompetitionEntry $entry, LtsUser $reviewer): CompetitionEntry
    {
        return $this->withDuplicateTranslation(fn (): CompetitionEntry => DB::transaction(function () use ($entry, $reviewer): CompetitionEntry {
            $lockedEntry = $this->lockEntry($entry);
            $competition = $this->lockCompetitionFor($lockedEntry);
            $approvedEntry = $this->approveLockedEntry($lockedEntry, $competition, $reviewer);
            app(SsbWorkflowNotificationService::class)->competitionEntryReviewed((string) $approvedEntry->getKey());

            return $approvedEntry;
        }));
    }

    public function approveWithPaymentProof(CompetitionEntry $entry, LtsUser $reviewer): CompetitionEntry
    {
        return $this->withDuplicateTranslation(fn (): CompetitionEntry => DB::transaction(function () use ($entry, $reviewer): CompetitionEntry {
            $lockedEntry = $this->lockEntry($entry);
            $competition = $this->lockCompetitionFor($lockedEntry);
            $this->ensureProcessableStatus($lockedEntry);
            $this->ensureRegistrationPhase($competition);
            $this->ensureActiveMasterRecords($lockedEntry);
            $this->ensureNoActiveDuplicate($lockedEntry);

            if (($lockedEntry->category->registration_fee ?? 0) < 1) {
                throw ValidationException::withMessages(['payment' => 'Kategori ini tidak memerlukan verifikasi pembayaran.']);
            }

            $invoice = CompetitionInvoice::query()->lockForUpdate()
                ->where('competition_entry_id', $lockedEntry->getKey())
                ->first();

            if ($invoice === null || $invoice->cancelled_at !== null) {
                throw ValidationException::withMessages(['invoice' => 'Tagihan aktif untuk pendaftaran ini tidak ditemukan.']);
            }

            $pendingPayment = CompetitionPayment::query()->lockForUpdate()
                ->where('competition_invoice_id', $invoice->getKey())
                ->where('status', CompetitionPaymentStatus::PendingVerification)
                ->whereNull('voided_at')
                ->first();

            if ($pendingPayment === null) {
                throw ValidationException::withMessages(['payment' => 'Belum ada bukti transfer yang menunggu verifikasi.']);
            }

            $paidAmount = (int) $invoice->payments()->where('status', CompetitionPaymentStatus::Verified)
                ->whereNull('voided_at')->sum('amount');
            $outstanding = (int) $invoice->amount - $paidAmount;

            if ($outstanding < 1 || (int) $pendingPayment->amount !== $outstanding) {
                throw ValidationException::withMessages(['payment' => 'Nominal bukti transfer tidak sesuai dengan sisa tagihan.']);
            }

            $pendingPayment->status = CompetitionPaymentStatus::Verified;
            $pendingPayment->reviewed_by_lts_user_id = $reviewer->getKey();
            $pendingPayment->reviewed_at = now();
            $pendingPayment->recorded_by_lts_user_id = $reviewer->getKey();
            $pendingPayment->save();

            app(LtsWorkflowNotificationService::class)->invoiceSettled((string) $invoice->getKey(), $reviewer);
            $approvedEntry = $this->approveLockedEntry($lockedEntry, $competition, $reviewer);
            app(SsbWorkflowNotificationService::class)->competitionEntryReviewed((string) $approvedEntry->getKey());

            return $approvedEntry;
        }));
    }

    public function reject(CompetitionEntry $entry, LtsUser $reviewer, string $reason): CompetitionEntry
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['rejection_reason' => 'Alasan penolakan wajib diisi.']);
        }

        return DB::transaction(function () use ($entry, $reviewer, $reason): CompetitionEntry {
            $lockedEntry = $this->lockEntry($entry);
            $this->ensureProcessableStatus($lockedEntry);
            $this->rejectPendingPaymentProofs($lockedEntry, $reviewer, $reason);
            $this->cancelUnpaidRegistrationInvoice($lockedEntry, $reviewer, 'Pendaftaran ditolak oleh LTS.');

            $lockedEntry->status = CompetitionEntryStatus::Rejected;
            $lockedEntry->authorizeLifecycleTransition();
            $lockedEntry->review_started_at ??= now();
            $lockedEntry->reviewed_at = now();
            $lockedEntry->reviewed_by_lts_user_id = $reviewer->getKey();
            $lockedEntry->rejection_reason = $reason;
            $lockedEntry->save();
            app(SsbWorkflowNotificationService::class)->competitionEntryReviewed((string) $lockedEntry->getKey());

            return $lockedEntry;
        });
    }

    public function withdraw(CompetitionEntry $entry, ?LtsUser $actor, string $reason): CompetitionEntry
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['withdrawal_reason' => 'Alasan penarikan wajib diisi.']);
        }

        return DB::transaction(function () use ($entry, $actor, $reason): CompetitionEntry {
            $lockedEntry = $this->lockEntry($entry);
            $competition = $this->lockCompetitionFor($lockedEntry);

            if (! $lockedEntry->status->canTransitionTo(CompetitionEntryStatus::Withdrawn)) {
                throw ValidationException::withMessages(['status' => 'Pendaftaran tidak dapat ditarik dari status saat ini.']);
            }

            if ($lockedEntry->status === CompetitionEntryStatus::Approved && $competition->status !== CompetitionStatus::Registration) {
                throw ValidationException::withMessages(['status' => 'Peserta yang disetujui hanya dapat ditarik selama masa pendaftaran.']);
            }

            if ($lockedEntry->status === CompetitionEntryStatus::Approved) {
                if ($lockedEntry->category->bracket()->exists()) {
                    throw ValidationException::withMessages(['status' => 'Tim tidak dapat ditarik setelah bagan CUP dibuat. Hubungi admin LTS untuk penanganan khusus.']);
                }

                app(CompetitionMatchService::class)->assertEntryCanWithdraw($lockedEntry);
                app(CompetitionGroupService::class)->removeForApprovedEntryWithdrawal($lockedEntry, $competition);
            }

            $this->cancelUnpaidRegistrationInvoice($lockedEntry, $actor, 'Pendaftaran ditarik: ' . $reason);

            $lockedEntry->status = CompetitionEntryStatus::Withdrawn;
            $lockedEntry->authorizeLifecycleTransition();
            $lockedEntry->withdrawn_at = now();
            $lockedEntry->withdrawn_by_lts_user_id = $actor?->getKey();
            $lockedEntry->withdrawal_reason = $reason;
            $lockedEntry->save();

            if ($actor !== null) {
                app(SsbWorkflowNotificationService::class)->competitionEntryRemoved((string) $lockedEntry->getKey());
            }

            return $lockedEntry;
        });
    }

    /**
     * Whether an approved entry should be removed through disqualification instead of a plain withdrawal:
     * the competition is running, or the entry is already part of matches or a bracket.
     */
    public function canBeDisqualified(CompetitionEntry $entry): bool
    {
        if ($entry->status !== CompetitionEntryStatus::Approved) {
            return false;
        }

        $competitionStatus = $entry->category->competition->status;

        if ($competitionStatus === CompetitionStatus::Active) {
            return true;
        }

        return $competitionStatus === CompetitionStatus::Registration
            && ($this->activeMatchesFor($entry)->exists() || $entry->category->bracket()->exists());
    }

    /**
     * Disqualifies an approved entry. Unplayed matches are awarded to the opponent as a 3-0 walkover and
     * bracket opponents advance. Played results stay on record; league tables stop counting the entry.
     */
    public function disqualify(CompetitionEntry $entry, LtsUser $actor, string $reason): CompetitionEntry
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['disqualification_reason' => 'Alasan diskualifikasi wajib diisi.']);
        }

        if (! $actor->is_active) {
            abort(403);
        }

        return DB::transaction(function () use ($entry, $actor, $reason): CompetitionEntry {
            $lockedEntry = $this->lockEntry($entry);
            $competition = $this->lockCompetitionFor($lockedEntry);

            if ($lockedEntry->status !== CompetitionEntryStatus::Approved) {
                throw ValidationException::withMessages(['status' => 'Hanya peserta yang sudah disetujui yang dapat didiskualifikasi.']);
            }

            if (! $this->canBeDisqualified($lockedEntry)) {
                throw ValidationException::withMessages(['status' => 'Diskualifikasi hanya untuk kompetisi yang sedang berjalan atau peserta yang sudah memiliki pertandingan/bagan. Gunakan Tarik pendaftaran pada masa pendaftaran.']);
            }

            $draftKnockout = CompetitionCategory::query()->whereKey($lockedEntry->competition_category_id)
                ->whereNotNull('knockout_qualifier_count')->whereNotNull('group_phase_closed_at')
                ->whereHas('bracket', fn ($query) => $query->where('status', CompetitionBracketStatus::Generated->value))->first();

            if ($draftKnockout !== null) {
                $format = $draftKnockout->format() ?? CompetitionCategoryFormat::LeaguePlayoff;

                throw ValidationException::withMessages(['status' => "Bagan {$format->secondPhaseName()} masih draf. Buka kembali fase {$format->firstPhaseName()} dulu sebelum mendiskualifikasi tim."]);
            }

            $matches = $this->activeMatchesFor($lockedEntry)->lockForUpdate()->orderBy('match_number')->get();
            $ongoing = $matches->first(fn (CompetitionMatch $match): bool => in_array($match->status, [CompetitionMatchStatus::Live, CompetitionMatchStatus::AwaitingResult], true));

            if ($ongoing !== null) {
                throw ValidationException::withMessages(['status' => "Pertandingan #{$ongoing->match_number} sedang berlangsung atau menunggu hasil. Selesaikan dan sahkan hasilnya terlebih dahulu."]);
            }

            $lockedEntry->status = CompetitionEntryStatus::Disqualified;
            $lockedEntry->authorizeLifecycleTransition();
            $lockedEntry->disqualified_at = now();
            $lockedEntry->disqualified_by_lts_user_id = $actor->getKey();
            $lockedEntry->disqualification_reason = $reason;
            $lockedEntry->save();

            $this->awardUnplayedMatches($lockedEntry, $matches, $actor, $reason);
            app(SsbWorkflowNotificationService::class)->competitionEntryRemoved((string) $lockedEntry->getKey());

            $this->rebuildAfterDisqualification($lockedEntry, $matches);

            return $lockedEntry;
        });
    }

    /** @return Builder<CompetitionMatch> */
    private function activeMatchesFor(CompetitionEntry $entry): Builder
    {
        return CompetitionMatch::query()
            ->where('status', '!=', CompetitionMatchStatus::Cancelled->value)
            ->where(function (Builder $query) use ($entry): void {
                $query->where('home_entry_id', $entry->getKey())->orWhere('away_entry_id', $entry->getKey());
            });
    }

    /** @param Collection<int, CompetitionMatch> $matches */
    private function awardUnplayedMatches(CompetitionEntry $entry, Collection $matches, LtsUser $actor, string $reason): void
    {
        $results = app(MatchResultService::class);
        $brackets = app(CompetitionBracketService::class);
        $note = "Menang WO: {$entry->display_name} didiskualifikasi. Alasan: {$reason}";
        $tieWinners = [];

        $unplayed = $matches->filter(fn (CompetitionMatch $match): bool => in_array($match->status, [
            CompetitionMatchStatus::Draft,
            CompetitionMatchStatus::Scheduled,
            CompetitionMatchStatus::Postponed,
        ], true));

        foreach ($unplayed as $match) {
            $opponentId = $match->home_entry_id === $entry->getKey() ? $match->away_entry_id : $match->home_entry_id;

            if ($opponentId === null) {
                $this->cancelMatchWithoutOpponent($match, $reason);

                continue;
            }

            $opponent = CompetitionEntry::query()->findOrFail($opponentId);
            $results->confirmWalkover($match, $opponent, $note, $actor);

            if ($match->competition_bracket_tie_id !== null) {
                $tieWinners[$match->competition_bracket_tie_id] = $opponent;
            }
        }

        foreach ($tieWinners as $tieId => $opponent) {
            $brackets->forceTieWinner(CompetitionBracketTie::query()->findOrFail($tieId), $opponent);
        }
    }

    private function cancelMatchWithoutOpponent(CompetitionMatch $match, string $reason): void
    {
        $hasDependents = CompetitionMatch::query()
            ->where('status', '!=', CompetitionMatchStatus::Cancelled->value)
            ->where(function (Builder $query) use ($match): void {
                $query->where('home_source_match_id', $match->getKey())->orWhere('away_source_match_id', $match->getKey());
            })->exists();

        if ($hasDependents) {
            throw ValidationException::withMessages(['status' => "Pertandingan #{$match->match_number} belum memiliki lawan dan menjadi sumber pertandingan lain. Batalkan pertandingan turunannya terlebih dahulu."]);
        }

        $match->status = CompetitionMatchStatus::Cancelled;
        $match->status_reason = "Peserta didiskualifikasi: {$reason}";
        $match->authorizeLifecycleTransition();
        $match->save();
    }

    /** @param Collection<int, CompetitionMatch> $matches */
    private function rebuildAfterDisqualification(CompetitionEntry $entry, Collection $matches): void
    {
        $standings = app(StandingsService::class);
        $rebuilt = [];

        foreach ($matches->whereNull('competition_round_id') as $match) {
            $scope = (string) ($match->competition_group_id ?? 'category');

            if (isset($rebuilt[$scope])) {
                continue;
            }

            $rebuilt[$scope] = true;
            $standings->rebuildForMatch($match);
        }

        app(PlayerStatisticsService::class)->rebuildCategory(CompetitionCategory::query()->findOrFail((string) $entry->competition_category_id));
    }

    private function approveLockedEntry(CompetitionEntry $entry, Competition $competition, LtsUser $reviewer): CompetitionEntry
    {
        $this->ensureProcessableStatus($entry);
        $this->ensureRegistrationPhase($competition);
        $this->ensureCategoryAcceptsEntries($entry->category);
        $this->ensureActiveMasterRecords($entry);
        $this->ensureNoActiveDuplicate($entry);
        $this->ensureRegistrationInvoiceSettled($entry);

        $entry->status = CompetitionEntryStatus::Approved;
        $entry->authorizeLifecycleTransition();
        $entry->review_started_at ??= now();
        $entry->reviewed_at = now();
        $entry->reviewed_by_lts_user_id = $reviewer->getKey();
        $entry->save();

        app(CompetitionRosterService::class)->verifyPendingForEntryApproval($entry, $reviewer);

        return $entry;
    }

    private function ensureRegistrationInvoiceSettled(CompetitionEntry $entry): void
    {
        if (($entry->category->registration_fee ?? 0) < 1) {
            return;
        }

        $invoice = CompetitionInvoice::query()->lockForUpdate()
            ->where('competition_entry_id', $entry->getKey())
            ->first();

        if ($invoice === null || $invoice->cancelled_at !== null) {
            throw ValidationException::withMessages(['invoice' => 'Tagihan kompetisi belum tersedia atau sudah dibatalkan.']);
        }

        $paidAmount = (int) $invoice->payments()->where('status', CompetitionPaymentStatus::Verified)
            ->whereNull('voided_at')->sum('amount');

        if ($paidAmount < (int) $invoice->amount) {
            throw ValidationException::withMessages(['payment' => 'Pendaftaran baru dapat disetujui setelah tagihan lunas dan pembayaran diverifikasi LTS.']);
        }
    }

    private function rejectPendingPaymentProofs(CompetitionEntry $entry, LtsUser $reviewer, string $reason): void
    {
        $invoice = $entry->invoice()->lockForUpdate()->first();

        if ($invoice === null) {
            return;
        }

        $pendingPayments = $invoice->payments()
            ->where('status', CompetitionPaymentStatus::PendingVerification)
            ->lockForUpdate()
            ->get();

        foreach ($pendingPayments as $payment) {
            $payment->status = CompetitionPaymentStatus::Rejected;
            $payment->reviewed_by_lts_user_id = $reviewer->getKey();
            $payment->reviewed_at = now();
            $payment->rejection_reason = 'Pendaftaran ditolak: ' . $reason;
            $payment->save();
        }
    }

    private function lockEntry(CompetitionEntry $entry): CompetitionEntry
    {
        return CompetitionEntry::query()
            ->lockForUpdate()
            ->with(['category.competition', 'tenant', 'tournamentTeam'])
            ->whereKey((string) $entry->getKey())
            ->firstOrFail();
    }

    private function lockCompetitionFor(CompetitionEntry $entry): Competition
    {
        return Competition::query()->lockForUpdate()->findOrFail($entry->category->competition_id);
    }

    private function ensureCompetitionAcceptsDrafts(Competition $competition): void
    {
        if (! in_array($competition->status, [CompetitionStatus::Draft, CompetitionStatus::Registration], true)) {
            throw ValidationException::withMessages(['competition_id' => 'Draf pendaftaran hanya dapat dibuat saat kompetisi berstatus Draf atau Pendaftaran.']);
        }
    }

    private function ensureCategoryBelongsToCompetition(CompetitionCategory $category, Competition $competition): void
    {
        if ($category->competition_id !== $competition->getKey()) {
            throw ValidationException::withMessages(['competition_category_id' => 'Kategori harus berasal dari kompetisi yang dipilih.']);
        }
    }

    private function ensureCategoryAcceptsEntries(CompetitionCategory $category): void
    {
        if ($category->bracket()->exists()) {
            throw ValidationException::withMessages(['competition_category_id' => 'Pendaftaran kelompok usia ini sudah ditutup karena bagan CUP telah dibuat.']);
        }
    }

    private function ensureRegistrationPhase(Competition $competition): void
    {
        if ($competition->status !== CompetitionStatus::Registration) {
            throw ValidationException::withMessages(['status' => 'Pendaftaran hanya dapat diproses saat kompetisi berada pada masa pendaftaran.']);
        }
    }

    private function ensureActiveMasterRecords(CompetitionEntry $entry): void
    {
        $category = CompetitionCategory::query()->lockForUpdate()->with('ageGroup')->findOrFail($entry->competition_category_id);

        if ($entry->tournament_team_id !== null) {
            $team = TournamentTeam::query()->lockForUpdate()
                ->where('tenant_id', $entry->tenant_id)
                ->findOrFail($entry->tournament_team_id);

            if ($entry->tenant_id === null || (string) $team->tenant_id !== (string) $entry->tenant_id) {
                throw ValidationException::withMessages(['tournament_team_id' => 'Tim harus berasal dari tenant pendaftar.']);
            }

            $this->ensureTeamAgeMatchesCategory($category, $team);
        } else {
            throw ValidationException::withMessages(['tournament_team_id' => 'Pendaftaran wajib menggunakan Tim Kompetisi SSB.']);
        }

        if (! $category->is_active) {
            throw ValidationException::withMessages(['competition_category_id' => 'Kategori harus aktif untuk mengajukan atau menyetujui pendaftaran.']);
        }

        $category->loadMissing('competition.zone');
        if ($category->competition instanceof Competition) {
            $this->ensureTenantEligibleForZone($category->competition, (string) $entry->tenant_id);
        }
    }

    private function ensureTenantEligibleForZone(Competition $competition, string $tenantId): void
    {
        if ($competition->lts_zone_id === null) {
            return;
        }

        $tenant = Tenant::query()->find($tenantId);

        if ($tenant instanceof Tenant && $tenant->isEligibleForCompetition($competition)) {
            return;
        }

        $zone = $tenant?->resolvedZone();

        throw ValidationException::withMessages([
            'competition_id' => $zone instanceof LtsZone
                ? 'Kompetisi ini hanya terbuka untuk zona wilayah ' . ($competition->zone?->name ?? 'yang ditentukan') . ' dan tidak sesuai dengan wilayah SSB Anda.'
                : 'Lengkapi alamat wilayah pada Profil Akademi agar zona kompetisi SSB tersinkronisasi sebelum mendaftar kompetisi berbasis zona.',
        ]);
    }

    private function ensureTeamAgeMatchesCategory(CompetitionCategory $category, TournamentTeam $team): void
    {
        $category->loadMissing('ageGroup');
        $team->loadMissing(['ageClass', 'squad.ageClass']);

        if (! $category->ageGroup?->is_active) {
            throw ValidationException::withMessages(['competition_category_id' => 'Kelompok usia harus aktif untuk pendaftaran kompetisi.']);
        }

        $categoryAge = $category->ageGroup->age;
        $teamAge = $team->resolvedAge();

        if ($teamAge === null || $teamAge !== $categoryAge) {
            throw ValidationException::withMessages(['tournament_team_id' => 'Usia tim SSB harus sama dengan kelompok usia kompetisi.']);
        }
    }

    private function ensureNoActiveDuplicate(CompetitionEntry $entry): void
    {
        $query = CompetitionEntry::query()
            ->where('competition_category_id', $entry->competition_category_id)
            ->where('normalized_display_name', CompetitionEntry::normalizeDisplayName($entry->display_name))
            ->whereNotIn('status', [CompetitionEntryStatus::Rejected->value, CompetitionEntryStatus::Withdrawn->value]);

        $query->where('tournament_team_id', $entry->tournament_team_id);

        if ($entry->exists) {
            $query->whereKeyNot($entry->getKey());
        }

        if ($query->exists()) {
            throw ValidationException::withMessages(['display_name' => 'Tim ini sudah memiliki pendaftaran aktif pada kategori tersebut.']);
        }
    }

    private function ensureProcessableStatus(CompetitionEntry $entry): void
    {
        if (! in_array($entry->status, [CompetitionEntryStatus::Submitted, CompetitionEntryStatus::UnderReview], true)) {
            throw ValidationException::withMessages(['status' => 'Perubahan status pendaftaran tidak diperbolehkan.']);
        }
    }

    private function ensureStatus(CompetitionEntry $entry, CompetitionEntryStatus $expected): void
    {
        if ($entry->status !== $expected) {
            throw ValidationException::withMessages(['status' => 'Perubahan status pendaftaran tidak diperbolehkan.']);
        }
    }

    private function cancelUnpaidRegistrationInvoice(CompetitionEntry $entry, ?LtsUser $actor, string $reason): void
    {
        $invoice = $entry->invoice()->lockForUpdate()->first();

        if ($invoice === null || $invoice->cancelled_at !== null) {
            return;
        }

        if ($invoice->payments()
            ->whereIn('status', [CompetitionPaymentStatus::PendingVerification, CompetitionPaymentStatus::Verified])
            ->whereNull('voided_at')->exists()) {
            throw ValidationException::withMessages(['invoice' => 'Tagihan sudah memiliki pembayaran. Batalkan atau kembalikan pembayaran sebelum menolak atau menarik pendaftaran.']);
        }

        $invoice->forceFill([
            'cancelled_at' => now(),
            'cancelled_by_lts_user_id' => $actor?->getKey(),
            'cancellation_reason' => $reason,
        ])->save();
    }

    /** @param callable(): CompetitionEntry $callback */
    private function withDuplicateTranslation(callable $callback): CompetitionEntry
    {
        try {
            return $callback();
        } catch (QueryException $exception) {
            if (str_contains($exception->getMessage(), 'competition_entries_one_active_team')) {
                throw ValidationException::withMessages(['display_name' => 'Tim ini sudah memiliki pendaftaran aktif pada kategori tersebut.']);
            }

            throw $exception;
        }
    }
}
