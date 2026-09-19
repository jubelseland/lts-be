<?php

namespace App\Models;

use Guava\Calendar\Contracts\Eventable;
use Guava\Calendar\ValueObjects\CalendarEvent as CalendarEventValueObject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CalendarEvent extends Model implements Eventable
{
    use HasFactory;
    use HasUuids;

    public const TYPE_HOLIDAY = 'holiday';

    public const TYPE_EVENT = 'event';

    protected $fillable = ['tenant_id', 'title', 'type', 'start_date', 'end_date', 'affects_training', 'notes'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'affects_training' => 'boolean'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function toCalendarEvent(): CalendarEventValueObject
    {
        $isHolidayLike = $this->type === self::TYPE_HOLIDAY || $this->affects_training;

        return CalendarEventValueObject::make($this)
            ->title($this->title)
            ->start($this->start_date->startOfDay())
            // vkurko/FullCalendar all-day end is exclusive.
            ->end($this->end_date->copy()->addDay()->startOfDay())
            ->allDay()
            ->backgroundColor($isHolidayLike ? '#dc2626' : '#2563eb')
            ->textColor('#ffffff');
    }
}
