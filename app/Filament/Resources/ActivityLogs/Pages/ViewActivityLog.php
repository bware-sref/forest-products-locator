<?php

namespace App\Filament\Resources\ActivityLogs\Pages;

use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use Filament\Resources\Pages\ViewRecord;

class ViewActivityLog extends ViewRecord
{
    protected static string $resource = ActivityLogResource::class;

    /**
     * e.g. "Mill #12: updated", since most descriptions are just the event.
     */
    public function getTitle(): string
    {
        $record = ActivityLogResource::recordLabel($this->record);
        $description = $this->record->description ?: 'Activity log entry';

        return $record ? "{$record}: {$description}" : ucfirst($description);
    }
}
