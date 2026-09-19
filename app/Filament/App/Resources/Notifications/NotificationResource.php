<?php

namespace App\Filament\App\Resources\Notifications;

use App\Filament\App\Resources\TenantResource;
use App\Models\Notification;
use App\Models\User;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class NotificationResource extends TenantResource
{
    protected static ?string $model = Notification::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Manajemen Konten';

    protected static ?string $navigationLabel = 'Notifikasi';

    protected static ?string $modelLabel = 'Notifikasi';

    protected static ?string $pluralModelLabel = 'Notifikasi';

    protected static string $viewPermission = 'notification.view';

    protected static array $formFields = ['user_id' => ['type' => 'relation', 'model' => 'App\Models\User', 'display' => 'email'], 'type' => 'text', 'title_id' => 'text', 'message_id' => 'textarea', 'read_at' => 'datetime'];

    protected static array $tableFields = ['user.email' => 'text', 'title_id' => 'text', 'type' => 'badge', 'read_at' => 'datetime'];

    protected static array $filters = [];

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if ($user instanceof User && ! $user->hasRole('admin')) {
            $query->where('user_id', $user->id);
        }

        return $query;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageNotifications::route('/'),
        ];
    }
}
