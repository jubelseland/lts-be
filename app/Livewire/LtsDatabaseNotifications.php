<?php

namespace App\Livewire;

class LtsDatabaseNotifications extends OperatorDatabaseNotifications
{
    public function getEmptyStateDescription(): string
    {
        return 'Pendaftaran, pembayaran, dan pertandingan yang perlu ditindaklanjuti akan muncul di sini.';
    }
}
