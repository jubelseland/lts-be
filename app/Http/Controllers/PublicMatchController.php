<?php

namespace App\Http\Controllers;

use App\Enums\CompetitionMatchSlotSource;
use App\Models\CompetitionMatch;
use App\Services\MatchLiveSnapshotService;
use App\Services\PublicMatchReadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicMatchController extends Controller
{
    public function index(Request $request, PublicMatchReadService $read): View
    {
        return view('matches.index', [
            ...$read->index($request),
            'metaTitle' => 'Pertandingan Liga TopSkor',
            'metaDescription' => 'Jadwal dan hasil resmi pertandingan Liga TopSkor.',
            'canonicalUrl' => route('public.matches.index'),
        ]);
    }

    public function show(CompetitionMatch $match, PublicMatchReadService $read, MatchLiveSnapshotService $snapshots): View
    {
        $match = $read->publicMatch($match);
        $homeName = $match->homeEntry?->display_name ?? $this->sourceLabel($match->home_source_type, $match->homeSourceMatch);
        $awayName = $match->awayEntry?->display_name ?? $this->sourceLabel($match->away_source_type, $match->awaySourceMatch);
        $title = $homeName . ' vs ' . $awayName . ' — ' . $match->category->competition->name;

        return view('matches.show', [
            'match' => $match,
            'snapshot' => $snapshots->forMatch($match),
            'metaTitle' => $title . ' | Liga TopSkor',
            'metaDescription' => 'Informasi pertandingan ' . $title . '.',
            'canonicalUrl' => route('public.matches.show', ['match' => $match->getKey()]),
        ]);
    }

    public function live(CompetitionMatch $match, PublicMatchReadService $read, MatchLiveSnapshotService $snapshots): JsonResponse
    {
        $publicMatch = $read->publicMatch($match);

        return response()->json($snapshots->forMatch($publicMatch))
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex');
    }

    private function sourceLabel(CompetitionMatchSlotSource $sourceType, ?CompetitionMatch $sourceMatch): string
    {
        if ($sourceType === CompetitionMatchSlotSource::Direct || $sourceMatch === null) {
            return 'Peserta belum ditentukan';
        }

        $outcome = $sourceType === CompetitionMatchSlotSource::Winner ? 'Pemenang' : 'Kalah';

        return $outcome . ' Match #' . $sourceMatch->match_number;
    }
}
