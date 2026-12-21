<?php

namespace Database\Seeders;

/**
 * Adds finished example competitions on top of the ready-to-run ones, for checking the public pages.
 *
 * Not called by DatabaseSeeder. Run it with: php artisan db:seed --class=CompletedCompetitionScenarioSeeder
 */
class CompletedCompetitionScenarioSeeder extends CompetitionFormatScenarioSeeder
{
    protected bool $includesCompletedExamples = true;
}
