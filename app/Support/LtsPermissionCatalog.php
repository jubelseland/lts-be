<?php

namespace App\Support;

class LtsPermissionCatalog
{
    /** @return list<array{key: string, label: string, group: string, description: string}> */
    public static function permissions(): array
    {
        return [
            self::permission('dashboard.view', 'View dashboard', 'Dashboard'),
            self::permission('clubs.view', 'View clubs', 'Clubs & Players'),
            self::permission('clubs.manage', 'Manage clubs', 'Clubs & Players'),
            self::permission('players.view', 'View players', 'Clubs & Players'),
            self::permission('players.manage', 'Manage players', 'Clubs & Players'),
            self::permission('players.verify', 'Verify players', 'Clubs & Players'),
            self::permission('competitions.view', 'View competitions', 'Competitions'),
            self::permission('competitions.manage', 'Manage competitions', 'Competitions'),
            self::permission('age-groups.view', 'View competition age groups', 'Competitions'),
            self::permission('age-groups.manage', 'Manage competition age groups', 'Competitions'),
            self::permission('entries.view', 'View entries', 'Competitions'),
            self::permission('entries.manage', 'Manage entries', 'Competitions'),
            self::permission('rosters.view', 'View rosters', 'Competitions'),
            self::permission('rosters.manage', 'Manage rosters', 'Competitions'),
            self::permission('rosters.verify', 'Verify rosters', 'Competitions'),
            self::permission('matches.view', 'View matches', 'Matches & Statistics'),
            self::permission('matches.manage', 'Manage matches', 'Matches & Statistics'),
            self::permission('match-events.manage', 'Manage match events', 'Matches & Statistics'),
            self::permission('results.manage', 'Manage official results', 'Matches & Statistics'),
            self::permission('statistics.view', 'View statistics', 'Matches & Statistics'),
            self::permission('statistics.rebuild', 'Rebuild statistics', 'Matches & Statistics'),
            self::permission('regions.view', 'View regions and zones', 'Regions & Venues'),
            self::permission('regions.manage', 'Manage regions and zones', 'Regions & Venues'),
            self::permission('venues.view', 'View venues', 'Regions & Venues'),
            self::permission('venues.manage', 'Manage venues', 'Regions & Venues'),
            self::permission('cms.view', 'View CMS', 'CMS'),
            self::permission('cms.news.manage', 'Manage news', 'CMS'),
            self::permission('cms.pages.manage', 'Manage pages', 'CMS'),
            self::permission('cms.banners.manage', 'Manage banners', 'CMS'),
            self::permission('cms.ecosystem-partners.manage', 'Manage ecosystem partners', 'CMS'),
            self::permission('cms.featured-ssbs.manage', 'Manage featured SSBs', 'CMS'),
            self::permission('competition-finance.view', 'View competition finance', 'Competition Finance'),
            self::permission('competition-finance.manage', 'Manage competition finance', 'Competition Finance'),
            self::permission('lts-users.view', 'View LTS users', 'Users & Access'),
            self::permission('lts-users.manage', 'Manage LTS users', 'Users & Access'),
            self::permission('lts-roles.view', 'View LTS roles', 'Users & Access'),
            self::permission('lts-roles.manage', 'Manage LTS roles', 'Users & Access'),
            self::permission('tenant-applications.view', 'View SSB applications', 'SSB Applications'),
            self::permission('tenant-applications.manage', 'Review SSB applications', 'SSB Applications'),
        ];
    }

    /** @return array<string, array{name: string, description: string, permissions: list<string>}> */
    public static function roles(): array
    {
        return [
            'superadmin' => [
                'name' => 'Super Admin LTS',
                'description' => 'Protected full-access LTS operator.',
                'permissions' => ['*'],
            ],
            'competition-admin' => [
                'name' => 'Competition Admin',
                'description' => 'Manages competition operations, clubs, players, regions, and venues.',
                'permissions' => [
                    'dashboard.view', 'clubs.view', 'clubs.manage', 'players.view', 'players.manage', 'players.verify',
                    'competitions.view', 'competitions.manage', 'age-groups.view', 'age-groups.manage',
                    'entries.view', 'entries.manage', 'rosters.view', 'rosters.manage',
                    'rosters.verify', 'matches.view', 'matches.manage', 'match-events.manage', 'results.manage',
                    'statistics.view', 'statistics.rebuild', 'regions.view', 'regions.manage', 'venues.view', 'venues.manage',
                ],
            ],
            'match-operator' => [
                'name' => 'Match Operator',
                'description' => 'Views competition context and operates matches, events, results, and statistics.',
                'permissions' => [
                    'dashboard.view', 'clubs.view', 'players.view', 'competitions.view', 'age-groups.view', 'entries.view', 'rosters.view',
                    'matches.view', 'matches.manage', 'match-events.manage', 'results.manage', 'statistics.view',
                ],
            ],
            'content-admin' => [
                'name' => 'Content Admin',
                'description' => 'Manages LTS public content.',
                'permissions' => [
                    'dashboard.view', 'cms.view', 'cms.news.manage', 'cms.pages.manage', 'cms.banners.manage',
                    'cms.ecosystem-partners.manage', 'cms.featured-ssbs.manage',
                ],
            ],
            'finance-admin' => [
                'name' => 'Finance Admin',
                'description' => 'Views and manages competition finance.',
                'permissions' => ['dashboard.view', 'competition-finance.view', 'competition-finance.manage'],
            ],
        ];
    }

    /** @return array{key: string, label: string, group: string, description: string} */
    private static function permission(string $key, string $label, string $group): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'group' => $group,
            'description' => $label,
        ];
    }
}
