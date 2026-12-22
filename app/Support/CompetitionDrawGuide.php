<?php

namespace App\Support;

use App\Enums\CompetitionCategoryFormat;
use App\Enums\CompetitionMatchStatus;
use App\Models\CompetitionCategory;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionStanding;
use App\Models\CompetitionStandingOverride;
use App\Services\CompetitionGroupQualificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Says in plain words which draws of a group stage are still needed, which are done and what each one decides.
 *
 * @phpstan-type GuideItem array{tone: string, title: string, detail: string}
 * @phpstan-type GuideSection array{id: ?string, name: string, tone: string, badge: string, items: list<GuideItem>}
 */
class CompetitionDrawGuide
{
    public function __construct(private readonly CompetitionGroupQualificationService $qualification) {}

    /**
     * @return array{tone: string, headline: string, groups: list<GuideSection>, bestRanked: ?GuideSection}|null
     */
    public function forCategory(CompetitionCategory $category): ?array
    {
        if ($category->format() !== CompetitionCategoryFormat::GroupKnockout) {
            return null;
        }

        $groups = $category->groups()->get();

        if ($groups->isEmpty()) {
            return null;
        }

        $split = $this->qualification->quotaSplit($category);
        $closed = $category->isFirstPhaseClosed() || $category->isFinished();
        $required = $this->qualification->requiredGroupTies($category)
            ->map(fn (array $tie): string => $tie['group']->getKey() . '|' . $tie['tied']->first()->tie_group)
            ->all();
        $rows = CompetitionStanding::query()->where('competition_category_id', $category->getKey())
            ->whereNotNull('competition_group_id')->with('entry')->orderBy('rank')->get()->groupBy('competition_group_id');

        $sections = [];
        foreach ($groups as $group) {
            $sections[] = $this->groupSection($group, $rows->get($group->getKey(), collect()), $required, $split, $closed);
        }

        $unfinished = collect($sections)->contains('badge', 'Menunggu hasil');
        $bestRanked = $split->bestRanked > 0 ? $this->bestRankedSection($category, $split, $closed, $unfinished) : null;
        $waitingOnDraw = collect($sections)->push($bestRanked)->filter()->where('badge', 'Wajib diundi')->pluck('name');

        return [
            ...match (true) {
                $closed => ['tone' => 'success', 'headline' => 'Fase grup sudah ditutup. Tidak ada lagi yang perlu diundi.'],
                $waitingOnDraw->isNotEmpty() => ['tone' => 'danger', 'headline' => 'Yang harus kamu undi sekarang: ' . $waitingOnDraw->join(', ', ' dan ') . '.'],
                $unfinished => ['tone' => 'gray', 'headline' => 'Belum perlu mengundi. Selesaikan dulu semua pertandingan grup.'],
                default => ['tone' => 'success', 'headline' => 'Tidak ada undian wajib. Lanjutkan dengan "Tutup fase grup" di menu Grup & Jadwal.'],
            },
            'groups' => $sections,
            'bestRanked' => $bestRanked,
        ];
    }

    /**
     * The title of the draw form for level teams of one table.
     *
     * @param  Collection<int, CompetitionStanding>  $tied
     */
    public static function drawHeading(Collection $tied): string
    {
        $group = $tied->first()?->group?->name;

        return 'Urutkan ' . self::positions($tied) . ($group === null ? ' klasemen' : " {$group}");
    }

    /** @param  Collection<int, CompetitionStanding>  $tied */
    public static function drawDescription(Collection $tied): string
    {
        return 'Kamu sedang menentukan ' . self::positions($tied) . ' untuk ' . self::names($tied) . ', yang nilainya sama persis di semua kriteria. '
            . 'Undi dulu di depan perwakilan tim, lalu isi sesuai hasilnya.';
    }

    /**
     * @param  Collection<int, CompetitionStanding>  $rows
     * @param  list<string>  $required
     * @return GuideSection
     */
    private function groupSection(CompetitionGroup $group, Collection $rows, array $required, CompetitionQuotaSplit $split, bool $closed): array
    {
        $section = ['id' => (string) $group->getKey(), 'name' => $group->name];
        $matches = CompetitionMatch::query()->where('competition_group_id', $group->getKey())
            ->where('status', '!=', CompetitionMatchStatus::Cancelled->value);
        $pending = (clone $matches)->where(fn (Builder $query) => $query
            ->where('status', '!=', CompetitionMatchStatus::Completed->value)
            ->orWhereDoesntHave('result', fn (Builder $result) => $result->where('status', 'confirmed')))->count();

        if (! $closed && ($pending > 0 || (clone $matches)->doesntExist())) {
            return [...$section, 'tone' => 'gray', 'badge' => 'Menunggu hasil', 'items' => [[
                'tone' => 'gray',
                'title' => $pending > 0 ? "{$pending} pertandingan belum punya hasil resmi." : 'Jadwal grup belum dibuat.',
                'detail' => 'Urutan masih bisa berubah, jadi belum perlu diundi.',
            ]]];
        }

        $items = $rows->where('decided_by_draw', true)->groupBy('tie_group')->values()
            ->map(fn (Collection $drawn): array => [
                'tone' => 'success',
                'title' => 'Sudah diundi: ' . $drawn->map(fn (CompetitionStanding $row): string => "{$row->rank}. {$row->entry->display_name}")->join(', ') . '.',
                'detail' => $closed ? 'Sudah dipakai saat menutup fase grup.' : 'Salah isi? Buka tabel grup ini lalu klik "Batalkan urutan undian".',
            ]);

        if (! $closed) {
            $open = $rows->where('is_tied', true)->groupBy('tie_group')->values()->map(function (Collection $tied) use ($group, $required, $split): array {
                $what = self::positions($tied) . ': ' . self::names($tied);

                if (in_array($group->getKey() . '|' . $tied->first()->tie_group, $required, true)) {
                    return [
                        'tone' => 'danger',
                        'title' => "Wajib diundi, {$what}.",
                        'detail' => ($tied->min('rank') <= $split->perGroup
                            ? 'Menentukan siapa yang masuk ' . $split->perGroup . ' teratas grup.'
                            : 'Menentukan siapa wakil grup ini di perebutan peringkat ' . ($split->perGroup + 1) . ' terbaik.')
                            . ' Fase grup belum bisa ditutup sebelum ini diisi.',
                    ];
                }

                if ($tied->max('rank') <= $split->perGroup) {
                    return [
                        'tone' => 'warning',
                        'title' => "Boleh diundi, {$what}.",
                        'detail' => 'Semuanya sudah lolos. Undian hanya menentukan posisi di bagan; kalau dilewati, urutannya mengikuti abjad nama tim.',
                    ];
                }

                return ['tone' => 'gray', 'title' => "Tidak perlu diundi, {$what}.", 'detail' => 'Seri ini tidak mengubah siapa yang lolos.'];
            });
            $items = $open->concat($items);
        }

        $items = $items->values()->all();
        [$tone, $badge] = match (true) {
            collect($items)->contains('tone', 'danger') => ['danger', 'Wajib diundi'],
            collect($items)->contains('tone', 'warning') => ['warning', 'Opsional'],
            default => ['success', 'Sudah beres'],
        };

        return [...$section, 'tone' => $tone, 'badge' => $badge, 'items' => $items !== [] ? $items : [[
            'tone' => 'success', 'title' => 'Tidak ada tim yang seri.', 'detail' => 'Tidak ada yang perlu kamu lakukan di grup ini.',
        ]]];
    }

    /** @return GuideSection */
    private function bestRankedSection(CompetitionCategory $category, CompetitionQuotaSplit $split, bool $closed, bool $unfinished): array
    {
        $position = $split->perGroup + 1;
        $section = ['id' => null, 'name' => "peringkat {$position} terbaik"];
        $about = "Membandingkan peringkat {$position} antar grup. {$split->bestRanked} tim terbaik ikut lolos.";
        $make = fn (string $tone, string $badge, string $title, string $detail = ''): array => [
            ...$section, 'tone' => $tone, 'badge' => $badge, 'items' => [['tone' => $tone, 'title' => $title, 'detail' => trim("{$about} {$detail}")]],
        ];

        if (! $closed && $unfinished) {
            return $make('gray', 'Menunggu hasil', 'Menunggu semua grup selesai.');
        }

        $tied = $closed ? collect() : $this->qualification->tiedAtBestRankedLine($category);

        if ($tied->isNotEmpty()) {
            return $make('danger', 'Wajib diundi', 'Wajib diundi: ' . $tied->pluck('display_name')->join(', ', ' dan ') . '.', 'Diisi di menu Grup & Jadwal, bukan di tabel ini.');
        }

        $drawn = CompetitionStandingOverride::query()->where('competition_category_id', $category->getKey())
            ->whereNull('competition_group_id')->with('entry')->orderBy('position')->get();

        if ($drawn->isNotEmpty()) {
            return $make(
                'success',
                'Sudah beres',
                'Sudah diundi: ' . $drawn->map(fn (CompetitionStandingOverride $override): string => $override->entry->display_name)->join(', lalu ') . '.',
                $closed ? '' : 'Salah isi? Batalkan lewat menu Grup & Jadwal.',
            );
        }

        return $make('success', 'Sudah beres', 'Tidak ada seri di perebutan ini.');
    }

    /** @param  Collection<int, CompetitionStanding>  $tied */
    private static function positions(Collection $tied): string
    {
        return 'peringkat ' . $tied->pluck('rank')->sort()->join(', ', ' dan ');
    }

    /** @param  Collection<int, CompetitionStanding>  $tied */
    private static function names(Collection $tied): string
    {
        return $tied->map(fn (CompetitionStanding $row): string => $row->entry->display_name)->join(', ', ' dan ');
    }
}
