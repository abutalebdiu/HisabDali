<?php

namespace App\Modules\PrintTemplates\Support;

use App\Models\Business;
use App\Modules\PrintTemplates\Models\PrintTemplate;
use App\Support\Audit\Audit;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * M12.08 The logo of a print template. The file sits on the private disk
 * (PrintTemplateSettings logo.disk, "local") under
 * businesses/{business}/print-templates/{uuid}.{ext}, never on the public
 * disk. A print page draws it inline as a data URI, so the panel page, the
 * browser's "Save as PDF" and a shared signed memo link all show it with
 * no file route to guard. Size and type are limited in settings
 * (logo.max_kb, logo.mimes). Added by hand.
 */
final class PrintLogo
{
    public static function disk(): Filesystem
    {
        return Storage::disk((string) PrintTemplateSettings::get('logo.disk'));
    }

    /** Keep a new logo for the template; the old file is removed. */
    public static function store(PrintTemplate $template, UploadedFile $file, Business $business): void
    {
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'png');
        $folder = 'businesses/'.$business->getKey().'/print-templates';
        $path = self::disk()->putFileAs($folder, $file, (string) Str::uuid7().'.'.$ext);

        if ($path === false) {
            throw new \RuntimeException('Logo could not be stored.');
        }

        $old = $template->logo_path;
        $template->forceFill(['logo_path' => $path, 'logo_mime' => (string) ($file->getMimeType() ?: 'image/png')])->save();

        if ($old && $old !== $path) {
            self::disk()->delete($old);
        }

        Audit::record('core.business.print_template.logo', $template,
            summary: __('print_templates.audit.logo', ['name' => $template->name], 'bn'), business: $business);
    }

    public static function remove(PrintTemplate $template): void
    {
        if ($template->logo_path) {
            self::disk()->delete($template->logo_path);
        }

        $template->forceFill(['logo_path' => null, 'logo_mime' => null])->save();
    }

    /** data:image/...;base64,... or null when there is no logo (or it is missing or too big). */
    public static function dataUri(PrintTemplate $template): ?string
    {
        $path = $template->logo_path;

        if (! $path || ! self::disk()->exists($path)) {
            return null;
        }

        $max = (int) PrintTemplateSettings::get('logo.max_kb') * 1024;

        if ($max > 0 && self::disk()->size($path) > $max) {
            return null;
        }

        $mime = (string) ($template->logo_mime ?: 'image/png');

        if (! str_starts_with($mime, 'image/')) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode((string) self::disk()->get($path));
    }
}
