<?php

namespace Database\Seeders\Concerns;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionRosterStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionRoster;
use App\Models\LtsUser;
use App\Models\Student;
use App\Models\TournamentTeam;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionRosterService;
use RuntimeException;

/**
 * Registers a demo team in a competition category and walks it through approval and roster verification.
 */
trait RegistersApprovedDemoEntries
{
    private function approvedEntry(
        Competition $competition,
        CompetitionCategory $category,
        TournamentTeam $team,
        CompetitionEntryLifecycleService $lifecycle,
        LtsUser $actor,
    ): CompetitionEntry {
        $entry = CompetitionEntry::query()
            ->where('competition_category_id', $category->getKey())
            ->where('tournament_team_id', $team->getKey())
            ->first();

        $entry ??= $lifecycle->createTeamDraft($competition, $category, $team, 'Pendaftaran tim contoh dari SSB.');

        if ($entry->status === CompetitionEntryStatus::Draft) {
            $entry = $lifecycle->submit($entry, $actor);
        }

        if ($entry->status === CompetitionEntryStatus::Submitted) {
            $entry = $lifecycle->startReview($entry);
        }

        if ($entry->status === CompetitionEntryStatus::UnderReview) {
            $entry = $lifecycle->approve($entry, $actor);
        }

        if ($entry->status !== CompetitionEntryStatus::Approved) {
            throw new RuntimeException("Demo team [{$team->name}] does not have an approved competition entry.");
        }

        return $entry;
    }

    /**
     * @param  list<Student>  $students
     * @return list<CompetitionRoster>
     */
    private function verifiedCompetitionRoster(
        CompetitionEntry $entry,
        array $students,
        CompetitionRosterService $service,
        LtsUser $actor,
    ): array {
        $rosters = [];

        foreach ($students as $index => $student) {
            $roster = CompetitionRoster::query()
                ->where('competition_entry_id', $entry->getKey())
                ->where('student_id', $student->getKey())
                ->whereIn('status', [CompetitionRosterStatus::Pending, CompetitionRosterStatus::Verified])
                ->first();

            $roster ??= $service->addStudent($entry, $student, $actor, $index + 1);

            if ($roster->status === CompetitionRosterStatus::Pending) {
                $roster = $service->verify($roster, $actor, 'Verifikasi data pemain contoh.');
            }

            if ($roster->status !== CompetitionRosterStatus::Verified) {
                throw new RuntimeException("Student [{$student->getKey()}] does not have a verified competition roster.");
            }

            $rosters[] = $roster;
        }

        return $rosters;
    }
}
