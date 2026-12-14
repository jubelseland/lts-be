<?php

namespace App\Filament\Platform\Pages;

use App\Models\PlatformSetting;
use App\Services\DeploymentModePolicy;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class SubscriptionSettings extends Page
{
    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string | UnitEnum | null $navigationGroup = 'Langganan SaaS';

    protected static ?string $navigationLabel = 'Pengaturan Langganan';

    protected static ?string $title = 'Pengaturan Langganan';

    protected static ?string $slug = 'subscription-settings';

    protected static ?int $navigationSort = 4;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return parent::canAccess() && app(DeploymentModePolicy::class)->subscriptionBillingEnabled();
    }

    public function mount(): void
    {
        $settings = PlatformSetting::query()->findOrFail(1);

        $this->form->fill([
            'subscription_reminder_days' => $settings->subscription_reminder_days,
            'subscription_grace_days' => $settings->subscription_grace_days,
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label('Simpan')
                            ->icon(Heroicon::OutlinedCheck)
                            ->submit('save')
                            ->keyBindings(['mod+s']),
                    ])->alignEnd(),
                ]),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Pengingat dan penguncian')
                    ->columns(['md' => 2])
                    ->schema([
                        TextInput::make('subscription_reminder_days')
                            ->label('Ingatkan sebelum masa aktif habis')
                            ->helperText('Invoice perpanjangan terbit dan admin SSB diingatkan mulai sekian hari sebelum habis.')
                            ->suffix('hari')
                            ->integer()
                            ->required()
                            ->minValue(1)
                            ->maxValue(60),
                        TextInput::make('subscription_grace_days')
                            ->label('Masa tenggang setelah habis')
                            ->helperText('SSB masih bisa memakai layanan selama sekian hari. Isi 0 untuk langsung terkunci.')
                            ->suffix('hari')
                            ->integer()
                            ->required()
                            ->minValue(0)
                            ->maxValue(60),
                    ]),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        PlatformSetting::query()->findOrFail(1)->update($this->form->getState());

        Notification::make()->success()->title('Pengaturan langganan disimpan')->send();
    }
}
