<?php

namespace App\Livewire;

class PlatformDatabaseNotifications extends OperatorDatabaseNotifications
{
    public function getEmptyStateDescription(): string
    {
        return 'Bukti pembayaran, penarikan dana, dan pendaftaran SSB yang perlu ditindaklanjuti akan muncul di sini.';
    }
}
