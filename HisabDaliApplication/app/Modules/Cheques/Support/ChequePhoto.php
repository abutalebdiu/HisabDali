<?php

namespace App\Modules\Cheques\Support;

use App\Models\Business;
use App\Modules\Cheques\Models\Cheque;
use App\Support\Audit\Audit;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * M13.15 The optional photo of a cheque: private disk (ChequeSettings
 * photo.disk, "local") under businesses/{business}/cheques/{uuid}.{ext},
 * shown only through ChequeController::photo, which checks the right
 * first. Added by hand (batch 9).
 */
final class ChequePhoto
{
    public static function disk(): Filesystem
    {
        return Storage::disk((string) ChequeSettings::get('photo.disk'));
    }

    public static function store(Cheque $cheque, UploadedFile $file, Business $business): void
    {
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
        $path = self::disk()->putFileAs('businesses/'.$business->getKey().'/cheques', $file, (string) Str::uuid7().'.'.$ext);

        if ($path === false) {
            throw new \RuntimeException('Cheque photo could not be stored.');
        }

        $old = $cheque->photo_path;
        $cheque->forceFill(['photo_path' => $path, 'photo_mime' => (string) ($file->getMimeType() ?: 'image/jpeg')])->save();

        if ($old && $old !== $path) {
            self::disk()->delete($old);
        }

        Audit::record('core.ledger.cheque.photo', $cheque, summary: __('cheques.audit.photo', ['no' => $cheque->cheque_no], 'bn'), business: $business);
    }

    public static function remove(Cheque $cheque): void
    {
        if ($cheque->photo_path) {
            self::disk()->delete($cheque->photo_path);
        }

        $cheque->forceFill(['photo_path' => null, 'photo_mime' => null])->save();
    }
}
