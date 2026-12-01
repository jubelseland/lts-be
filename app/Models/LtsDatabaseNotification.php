<?php

namespace App\Models;

use Illuminate\Notifications\DatabaseNotification;

class LtsDatabaseNotification extends DatabaseNotification
{
    protected $table = 'lts_database_notifications';
}
