<?php

namespace App\Exports;

use App\Exports\Concerns\HasProfessionalExcelPresentation;
use App\Models\FinancePaymentAttempt;
use App\Models\User;
use App\Support\StudentValueLabel;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;

/** @implements FromCollection<int, array<int, mixed>> */
final class FinancePaymentAttemptExport extends SafeExcelValueBinder implements FromCollection, WithHeadings, WithStyles
{
    use HasProfessionalExcelPresentation;

    /** @param Builder<FinancePaymentAttempt> $query */
    public function __construct(
        private readonly Builder $query,
        private readonly User $actor,
    ) {}

    /** @return Collection<int, array<int, mixed>> */
    public function collection(): Collection
    {
        return $this->query
            ->with([
                'financeBill:id,student_id,invoice_number,title,status',
                'financeBill.student:id,student_code,name',
                'paymentMethod',
                'payment',
            ])
            ->get()
            ->map(fn (FinancePaymentAttempt $attempt): array => $this->mapAttempt($attempt));
    }

    public function headings(): array
    {
        return ['Nomor invoice', 'Kode siswa', 'Nama siswa', 'Tagihan', 'Nominal', 'Metode pembayaran', 'Penyedia', 'Referensi eksternal', 'Status', 'Diajukan pada', 'Diselesaikan pada'];
    }

    /** @return array<int, mixed> */
    private function mapAttempt(FinancePaymentAttempt $attempt): array
    {
        $createdAt = $attempt->getAttribute('created_at');
        $settledAt = data_get($attempt->payment, 'settled_at');

        return [
            $attempt->financeBill?->invoice_number,
            data_get($attempt->financeBill?->student, 'student_code'),
            data_get($attempt->financeBill?->student, 'name'),
            $attempt->financeBill?->title_id,
            $attempt->amount,
            $attempt->paymentMethod?->name,
            $attempt->provider,
            $attempt->external_reference,
            StudentValueLabel::status($attempt->status),
            $this->formatDate($createdAt instanceof CarbonInterface ? $createdAt : null),
            $this->formatDate($settledAt instanceof CarbonInterface ? $settledAt : null),
        ];
    }

    private function formatDate(?CarbonInterface $date): ?string
    {
        return $date === null
            ? null
            : CarbonImmutable::instance($date)->setTimezone(TenantTimezone::forUser($this->actor))->format('Y-m-d H:i:s');
    }
}
