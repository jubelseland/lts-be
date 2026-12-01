<?php

declare(strict_types=1);

namespace App\Filament\Platform\Pages;

use App\Models\PlatformUser;
use App\Services\ApplicationLogReader;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Resources\Concerns\HasTabs;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use UnitEnum;

/**
 * Read-only Platform application log viewer.
 *
 * @phpstan-type LogRecord array{filename: string, offset: int, timestamp: string, level: string, source: string, source_label: string, summary: string}
 */
final class ApplicationLogs extends Page implements HasTable
{
    use HasTabs;
    use InteractsWithTable;

    public const LEVELS = [
        'EMERGENCY' => 'emergency',
        'ALERT' => 'alert',
        'CRITICAL' => 'critical',
        'ERROR' => 'error',
        'WARNING' => 'warning',
        'NOTICE' => 'notice',
        'INFO' => 'info',
        'DEBUG' => 'debug',
    ];

    private const UNFILTERED_TAB = 'all-logs';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedDocumentMagnifyingGlass;

    protected static string | UnitEnum | null $navigationGroup = 'Operasional Platform';

    protected static ?string $navigationLabel = 'Log Aplikasi';

    protected static ?string $title = 'Log Aplikasi';

    protected static ?int $navigationSort = 6;

    protected string $view = 'filament.platform.pages.application-logs';

    protected Width | string | null $maxContentWidth = Width::Full;

    /** @var list<LogRecord> */
    public array $recordsCache = [];

    public ?string $recordsCacheKey = null;

    public int $recordsCacheTotal = 0;

    public static function canAccess(): bool
    {
        $user = auth('platform')->user();

        return $user instanceof PlatformUser && $user->is_active;
    }

    public function boot(): void
    {
        abort_unless(self::canAccess(), 403);
    }

    public function mount(): void
    {
        $this->loadDefaultActiveTab();
        $this->activeTab ??= self::UNFILTERED_TAB;
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        $levelCounts = app(ApplicationLogReader::class)->levelCounts();
        $tabs = [
            self::UNFILTERED_TAB => Tab::make('Semua level')
                ->id(self::UNFILTERED_TAB)
                ->badge(array_sum($levelCounts)),
        ];

        foreach (self::LEVELS as $label => $level) {
            $tabs[$level] = Tab::make(ucfirst(strtolower($label)))
                ->id($level)
                ->badge($levelCounts[$label] ?? 0);
        }

        return $tabs;
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (?array $filters, ?string $sortColumn, ?string $sortDirection, ?string $search, int $page, int $recordsPerPage): LengthAwarePaginator => $this->getLogRecords(
                $filters,
                $sortColumn,
                $sortDirection,
                $search,
                $page,
                $recordsPerPage,
            ))
            ->headerActions([
                Action::make('refreshLogs')
                    ->label('Muat ulang')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('gray')
                    ->action(function (): void {
                        app(ApplicationLogReader::class)->clearLevelSnapshotCache();
                        $this->recordsCacheKey = null;
                        $this->recordsCache = [];
                        $this->recordsCacheTotal = 0;
                    }),
            ])
            ->columns([
                TextColumn::make('level')
                    ->label('Level')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'EMERGENCY', 'ALERT', 'CRITICAL', 'ERROR' => 'danger',
                        'WARNING' => 'warning',
                        'NOTICE', 'INFO' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('summary')
                    ->label('Pesan')
                    ->searchable()
                    ->limit(90),
                TextColumn::make('source_label')
                    ->label('Sumber')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('timestamp')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i:s')
                    ->fontFamily('mono'),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('Detail')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->slideOver()
                    ->modalSubmitAction(false)
                    ->modalCancelAction(false)
                    ->modalHeading(fn (array $record): string => $record['summary'])
                    ->schema(fn (Schema $schema, array $record): Schema => $this->detailSchema($schema, $record)),
            ])
            ->filters([
                Filter::make('date')
                    ->label('Rentang tanggal')
                    ->schema([
                        DatePicker::make('from')->label('Dari tanggal'),
                        DatePicker::make('until')->label('Sampai tanggal'),
                    ])
                    ->columns(2),
                SelectFilter::make('file')
                    ->label('Berkas log')
                    ->options(fn (): array => collect(app(ApplicationLogReader::class)->availableFiles())
                        ->mapWithKeys(fn (array $file): array => [$file['filename'] => $file['label']])
                        ->all())
                    ->searchable(),
                SelectFilter::make('source')
                    ->label('Sumber')
                    ->options(fn (): array => array_combine(
                        app(ApplicationLogReader::class)->availableSources(),
                        app(ApplicationLogReader::class)->availableSources(),
                    ) ?: [])
                    ->searchable(),
            ])
            ->filtersFormWidth(Width::Large)
            ->filtersFormColumns(3)
            ->deferFilters(false)
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10);
    }

    /**
     * @param  array<string, mixed>|null  $filters
     * @return LengthAwarePaginator<int, LogRecord>
     */
    private function getLogRecords(
        ?array $filters,
        ?string $sortColumn,
        ?string $sortDirection,
        ?string $search,
        int $page,
        int $recordsPerPage,
    ): LengthAwarePaginator {
        $reader = app(ApplicationLogReader::class);
        $filterData = $filters ?? [];
        $file = $filterData['file']['value'] ?? null;
        $source = $filterData['source']['value'] ?? '';
        $dateFrom = $filterData['date']['from'] ?? null;
        $dateTo = $filterData['date']['until'] ?? null;
        $dateFrom = is_string($dateFrom) && $dateFrom !== '' ? $dateFrom : null;
        $dateTo = is_string($dateTo) && $dateTo !== '' ? $dateTo : null;
        $level = $this->activeTab === self::UNFILTERED_TAB ? '' : strtoupper((string) $this->activeTab);

        $cacheKey = hash('sha256', serialize([
            $file,
            $source,
            $dateFrom,
            $dateTo,
            $level,
            $search,
            $sortColumn,
            $sortDirection,
            $page,
            $recordsPerPage,
        ]));

        if ($this->recordsCacheKey !== $cacheKey) {
            $records = $reader->paginate(
                search: (string) $search,
                level: $level,
                dateFrom: is_string($dateFrom) ? $dateFrom : null,
                dateTo: is_string($dateTo) ? $dateTo : null,
                page: $page,
                perPage: $recordsPerPage,
                filename: is_string($file) && $file !== '' ? $file : null,
                source: is_string($source) ? $source : '',
            );

            $this->recordsCache = $records->items();
            $this->recordsCacheTotal = $records->total();
            $this->recordsCacheKey = $cacheKey;
        }

        return new LengthAwarePaginator(
            $this->recordsCache,
            $this->recordsCacheTotal,
            $recordsPerPage,
            $page,
            [
                'path' => request()->url(),
                'query' => request()->query(),
            ],
        );
    }

    /** @param LogRecord $record */
    private function detailSchema(Schema $schema, array $record): Schema
    {
        $detail = app(ApplicationLogReader::class)->find($record['filename'], $record['offset']);
        abort_if($detail === null, 404);

        $components = [
            Section::make('Informasi log')
                ->columns(2)
                ->schema([
                    TextEntry::make('timestamp')->label('Waktu')->state($detail['timestamp'])->fontFamily('mono'),
                    TextEntry::make('level')->label('Level')->state($detail['level'])->badge(),
                    TextEntry::make('source')->label('Sumber')->state($detail['source_label'])->badge(),
                    TextEntry::make('message')->label('Ringkasan')->state($detail['summary'])->columnSpanFull(),
                ]),
        ];

        if ($detail['json_context'] !== null) {
            $components[] = Section::make('Data JSON')
                ->description('Data konteks dipisahkan dari pesan agar mudah dibaca.')
                ->headerActions([$this->copyAction('copyJson', 'Salin JSON', $detail['json_context'])])
                ->schema([
                    TextEntry::make('json_context')
                        ->hiddenLabel()
                        ->state(new HtmlString('<span class="block whitespace-pre-wrap break-words rounded-lg bg-gray-950 p-4 text-sm text-gray-100">' . e($detail['json_context']) . '</span>'))
                        ->html()
                        ->fontFamily('mono')
                        ->columnSpanFull(),
                ]);
        }

        $components[] = Section::make('Log')
            ->description('Teks asli dari berkas log. Nilai sensitif tetap disamarkan.')
            ->headerActions([$this->copyAction('copyRawLog', 'Salin log asli', $detail['detail'])])
            ->schema([
                TextEntry::make('detail')
                    ->hiddenLabel()
                    ->state($detail['detail'])
                    ->fontFamily('mono')
                    ->extraAttributes(['class' => 'whitespace-pre-wrap break-words rounded-lg bg-gray-950 p-4 text-gray-100'])
                    ->columnSpanFull(),
            ]);

        return $schema->components($components);
    }

    private function copyAction(string $name, string $label, string $value): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->color('primary')
            ->actionJs('window.navigator.clipboard.writeText(' . Js::from($value) . ').then(() => $tooltip(' . Js::from($label . ' berhasil disalin') . ', { theme: $store.theme, timeout: 1800 }))');
    }
}
