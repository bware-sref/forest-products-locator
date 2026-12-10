<?php

namespace App\Filament\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Stored names for uploads, the way Backpack names them (its FileNameGenerator): the original name slugged, plus
 * four random characters so uploads with the same name don't overwrite each other, e.g. "Georgia Share.PNG" →
 * "georgia-share-a7Kq.png". Readable in storage/ and in image URLs, and matching the files Backpack stored.
 *
 * Every Filament FileUpload uses it (FilamentPanelProvider::boot()).
 */
class UploadedFileName
{
    public static function for(UploadedFile $file): string
    {
        $name = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'upload';
        $extension = strtolower($file->getClientOriginalExtension() ?: (string) $file->guessExtension());

        return $name.'-'.Str::random(4).($extension !== '' ? ".{$extension}" : '');
    }
}
