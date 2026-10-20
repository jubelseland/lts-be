<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\Students\Pages\ManageStudents;
use App\Filament\App\Resources\Students\StudentResource;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\Widget;
use Livewire\Attributes\On;

class StudentSummaryStats extends Widget
{
    use InteractsWithPageTable;

    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected string $view = 'filament.app.widgets.student-summary-stats';

    #[On('student-summary-updated')]
    public function refreshSummary(): void {}

    /** @return array{cards: list<array{label: string, value: string, description: string, tone: string, icon: Heroicon}>} */
    protected function getViewData(): array
    {
        $query = Filament::getCurrentPanel() === null
            ? StudentResource::getEloquentQuery()
            : $this->getPageTableQuery();
        $summary = (clone $query)
            ->without('user')
            ->reorder()
            ->select([])
            ->selectRaw(
                'COUNT(*) as total_students,
                COALESCE(SUM(CASE WHEN students.player_status = ? THEN 1 ELSE 0 END), 0) as active_students,
                COALESCE(SUM(CASE WHEN students.registration_status IN (?, ?) THEN 1 ELSE 0 END), 0) as pending_review,
                COALESCE(SUM(CASE WHEN students.registration_status = ? AND students.player_status IN (?, ?) THEN 1 ELSE 0 END), 0) as ready_to_activate',
                ['active', 'submitted', 'under_review', 'accepted', 'pending', 'inactive'],
            )
            ->first();
        $total = (int) ($summary?->total_students ?? 0);
        $active = (int) ($summary?->active_students ?? 0);
        $pendingReview = (int) ($summary?->pending_review ?? 0);
        $readyToActivate = (int) ($summary?->ready_to_activate ?? 0);

        return [
            'cards' => [
                [
                    'label' => 'Total siswa',
                    'value' => $this->formatCount($total),
                    'description' => 'Seluruh data siswa',
                    'tone' => 'primary',
                    'icon' => Heroicon::OutlinedUsers,
                ],
                [
                    'label' => 'Siswa aktif',
                    'value' => $this->formatCount($active),
                    'description' => 'Siap mengikuti latihan',
                    'tone' => 'success',
                    'icon' => Heroicon::OutlinedCheckCircle,
                ],
                [
                    'label' => 'Menunggu review',
                    'value' => $this->formatCount($pendingReview),
                    'description' => 'Pendaftaran perlu diproses',
                    'tone' => $pendingReview > 0 ? 'warning' : 'success',
                    'icon' => Heroicon::OutlinedClock,
                ],
                [
                    'label' => 'Perlu diaktifkan',
                    'value' => $this->formatCount($readyToActivate),
                    'description' => 'Sudah diterima, belum aktif',
                    'tone' => $readyToActivate > 0 ? 'info' : 'success',
                    'icon' => Heroicon::OutlinedPlayCircle,
                ],
            ],
        ];
    }

    protected function getTablePage(): string
    {
        return ManageStudents::class;
    }

    private function formatCount(int $count): string
    {
        return number_format($count, 0, ',', '.');
    }
}
