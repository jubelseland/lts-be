<?php

namespace App\Filament\App\Resources\MarketplaceProducts\RelationManagers;

use App\Enums\MarketplaceSizeScheme;
use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductVariant;
use App\Models\MarketplaceProductVariantSize;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MarketplaceProductVariantsRelationManager extends RelationManager
{
    protected static string $relationship = 'variants';

    protected static ?string $title = 'Varian produk';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $ownerRecord instanceof MarketplaceProduct
            && $user instanceof User
            && (string) $ownerRecord->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('marketplace.product.view'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components($this->formComponents());
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama varian')->searchable(),
                TextColumn::make('sku')->label('SKU')->searchable()->placeholder('-'),
                TextColumn::make('sizes')
                    ->label('Ukuran')
                    ->state(function (MarketplaceProductVariant $record): string {
                        $product = $this->getOwnerRecord();
                        $scheme = $product instanceof MarketplaceProduct ? $product->sizeScheme() : MarketplaceSizeScheme::Apparel;

                        return $record->sizes->map(fn (MarketplaceProductVariantSize $size): string => $scheme->label($size->size))->implode(', ') ?: '-';
                    }),
                TextColumn::make('variant_sizes_sum_stock_quantity')
                    ->label('Total stok')
                    ->state(fn (MarketplaceProductVariant $record): int => (int) $record->sizes
                        ->where('is_active', true)
                        ->sum('stock_quantity'))
                    ->numeric(),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with('sizes')
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->orderBy('id'))
            ->headerActions([
                Action::make('createVariant')
                    ->label('Tambah varian')
                    ->schema($this->formComponents())
                    ->visible(fn (): bool => self::canManage())
                    ->action(function (array $data): void {
                        $user = auth()->user();
                        $product = $this->getOwnerRecord();
                        abort_unless($user instanceof User && $product instanceof MarketplaceProduct, 403);
                        abort_unless(self::canManage() && (string) $product->tenant_id === (string) $user->tenant_id, 403);

                        $sizes = $data['sizes'] ?? [];
                        unset($data['sizes'], $data['size_selection']);
                        $variant = $product->variants()->create([...$data, 'tenant_id' => $user->tenant_id]);
                        $variant->sizes()->createMany(array_map(
                            fn (array $size): array => [...$size, 'tenant_id' => $user->tenant_id],
                            $sizes,
                        ));

                        Notification::make()->success()->title('Varian produk ditambahkan')->send();
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Edit varian')
                    ->mutateRecordDataUsing(function (array $data, MarketplaceProductVariant $record): array {
                        if (blank($data['image_paths'] ?? null) && filled($record->getRawOriginal('image_path'))) {
                            $data['image_paths'] = [$record->getRawOriginal('image_path')];
                        }

                        return $data;
                    })
                    ->visible(fn (): bool => self::canManage()),
                DeleteAction::make()
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip(fn (MarketplaceProductVariant $record): string => $record->hasOrderItems()
                        ? $record->deletionRestrictionMessage()
                        : 'Hapus varian')
                    ->disabled(fn (MarketplaceProductVariant $record): bool => $record->hasOrderItems())
                    ->visible(fn (): bool => self::canManage())
                    ->before(function (MarketplaceProductVariant $record, DeleteAction $action): void {
                        if (! $record->hasOrderItems()) {
                            return;
                        }

                        Notification::make()
                            ->warning()
                            ->title('Varian tidak dapat dihapus')
                            ->body($record->deletionRestrictionMessage())
                            ->send();

                        $action->halt();
                    }),
            ]);
    }

    /** @return array<int, Component> */
    private function formComponents(): array
    {
        $product = $this->getOwnerRecord();

        return MarketplaceProductResource::variantFormComponents(
            $product instanceof MarketplaceProduct ? $product->name_id : null,
            $product instanceof MarketplaceProduct ? (string) $product->tenant_id : auth()->user()?->tenant_id,
            $product instanceof MarketplaceProduct ? (string) $product->marketplace_category_id : null,
        );
    }

    private static function canManage(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('marketplace.product.manage'));
    }
}
