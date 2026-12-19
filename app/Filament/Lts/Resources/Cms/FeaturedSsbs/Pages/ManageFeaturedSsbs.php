<?php

namespace App\Filament\Lts\Resources\Cms\FeaturedSsbs\Pages;

use App\Filament\Lts\Resources\Cms\FeaturedSsbs\FeaturedSsbResource;
use App\Models\FeaturedSsb;
use App\Models\Tenant;
use App\Services\FeaturedSsbPreview;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

class ManageFeaturedSsbs extends ManageRecords
{
    protected static string $resource = FeaturedSsbResource::class;

    public function getTitle(): string | Htmlable
    {
        return 'SSB Pilihan Landing';
    }

    public function getSubheading(): string | Htmlable | null
    {
        return 'Pilih SSB yang tampil di bagian "Temukan SSB" halaman utama, lalu atur urutannya dengan menyeret.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('manageSsbs')
                ->label(fn (): string => FeaturedSsb::query()->exists() ? 'Ubah' : 'Tambah SSB')
                ->icon(fn (): Heroicon => FeaturedSsb::query()->exists() ? Heroicon::OutlinedPencilSquare : Heroicon::OutlinedPlus)
                ->modalHeading('Atur SSB di Landing')
                ->modalDescription('Centang SSB untuk menampilkannya di landing, lalu seret kartunya di pratinjau untuk mengatur urutan. Semua perubahan tersimpan otomatis.')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Selesai')
                ->modalWidth('4xl')
                ->fillForm(fn (): array => [
                    'featured' => $this->featuredTenantIds(),
                    'tenant_ids' => $this->activeFeaturedTenantIds(),
                ])
                ->schema([
                    Hidden::make('featured')
                        ->live()
                        ->afterStateUpdated(function (mixed $state, Set $set): void {
                            $this->saveOrder(array_values((array) $state));
                            $set('featured', $this->featuredTenantIds());
                            $set('tenant_ids', $this->activeFeaturedTenantIds());
                        }),
                    Placeholder::make('preview')
                        ->hiddenLabel()
                        ->content(fn (Get $get): HtmlString => new HtmlString(view('filament.featured-ssbs.preview', [
                            'statePath' => 'mountedActions.0.data.featured',
                            'preview' => app(FeaturedSsbPreview::class)->build(array_values((array) ($get('featured') ?? []))),
                        ])->render())),
                    CheckboxList::make('tenant_ids')
                        ->label('Pilih SSB untuk ditampilkan')
                        ->options(fn (): array => $this->activeTenantOptions())
                        ->searchable()
                        ->searchPrompt('Cari nama SSB atau kota...')
                        ->noSearchResultsMessage('SSB tidak ditemukan')
                        ->bulkToggleable()
                        ->live()
                        ->columns(['default' => 1, 'sm' => 2])
                        ->afterStateUpdated(function (mixed $state, Set $set): void {
                            $this->syncSelection(array_values((array) $state));
                            $set('featured', $this->featuredTenantIds());
                            $set('tenant_ids', $this->activeFeaturedTenantIds());
                        }),
                ])
                ->visible(fn (): bool => static::getResource()::canCreate()),
        ];
    }

    /** @return list<string> */
    private function featuredTenantIds(): array
    {
        return FeaturedSsb::query()
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->pluck('tenant_id')
            ->map(fn (mixed $tenantId): string => (string) $tenantId)
            ->all();
    }

    /** @return list<string> */
    private function activeFeaturedTenantIds(): array
    {
        $active = Tenant::withLandingOnly()->where('status', 'active')->whereIn('id', $this->featuredTenantIds())->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();

        return array_values(array_filter($this->featuredTenantIds(), fn (string $id): bool => in_array($id, $active, true)));
    }

    /** @return array<string, string> */
    private function activeTenantOptions(): array
    {
        return Tenant::withLandingOnly()
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'main_city'])
            ->mapWithKeys(fn (Tenant $tenant): array => [
                $tenant->getKey() => filled($tenant->main_city) ? "{$tenant->name} · {$tenant->main_city}" : $tenant->name,
            ])
            ->all();
    }

    /**
     * Saves a dragged or trimmed list: SSBs missing from it are removed, the rest follow its order. Never creates rows.
     *
     * @param  array<int, mixed>  $orderedTenantIds
     */
    private function saveOrder(array $orderedTenantIds): void
    {
        abort_unless(static::getResource()::canCreate(), 403);

        $ordered = array_values(array_unique(array_filter($orderedTenantIds, 'is_string')));

        DB::transaction(function () use ($ordered): void {
            $existing = FeaturedSsb::query()->get()->keyBy(fn (FeaturedSsb $featured): string => (string) $featured->tenant_id);

            $existing
                ->reject(fn (FeaturedSsb $featured, string $tenantId): bool => in_array($tenantId, $ordered, true))
                ->each(fn (FeaturedSsb $featured): ?bool => $featured->delete());

            $position = 0;

            foreach ($ordered as $tenantId) {
                $existing->get($tenantId)?->update(['sort_order' => ++$position]);
            }
        });
    }

    /**
     * Applies the ticked boxes: newly ticked SSBs join the bottom, unticked active SSBs are removed.
     *
     * @param  array<int, mixed>  $selectedTenantIds
     */
    private function syncSelection(array $selectedTenantIds): void
    {
        abort_unless(static::getResource()::canCreate(), 403);

        $selected = array_values(array_filter($selectedTenantIds, 'is_string'));

        DB::transaction(function () use ($selected): void {
            $activeIds = Tenant::withLandingOnly()->where('status', 'active')->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();
            $existing = FeaturedSsb::query()->pluck('tenant_id')->map(fn (mixed $id): string => (string) $id)->all();

            FeaturedSsb::query()
                ->whereIn('tenant_id', array_diff(array_intersect($existing, $activeIds), $selected))
                ->delete();

            $newIds = Tenant::withLandingOnly()
                ->whereIn('id', array_diff(array_intersect($selected, $activeIds), $existing))
                ->orderBy('name')
                ->pluck('id');

            $position = (int) FeaturedSsb::query()->max('sort_order');

            foreach ($newIds as $tenantId) {
                FeaturedSsb::query()->create(['tenant_id' => $tenantId, 'sort_order' => ++$position]);
            }
        });
    }
}
