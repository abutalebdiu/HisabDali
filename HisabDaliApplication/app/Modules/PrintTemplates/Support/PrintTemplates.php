<?php

namespace App\Modules\PrintTemplates\Support;

use App\Models\Business;
use App\Modules\PrintTemplates\Models\PrintTemplate;
use App\Support\Audit\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * M12.08 Saving print templates: one default per document type (saving a
 * default clears the old default of that type), the logo, the audit line.
 * Added by hand.
 */
final class PrintTemplates
{
    public static function save(Business $business, ?PrintTemplate $template, array $data, ?UploadedFile $logo = null, bool $removeLogo = false): PrintTemplate
    {
        $template = DB::transaction(function () use ($business, $template, $data) {
            $creating = $template === null;
            $template ??= new PrintTemplate;
            $before = $creating ? [] : $template->only(array_keys($data));

            $template->fill($data);

            if ($creating) {
                $template->forceFill(['business_id' => $business->getKey()]);
            }

            if ($template->is_default) {
                PrintTemplate::query()->withoutGlobalScope('business')
                    ->where('business_id', $business->getKey())
                    ->where('doc_type', $template->doc_type)
                    ->where('is_default', true)
                    ->when($template->exists, fn ($q) => $q->whereKeyNot($template->getKey()))
                    ->lockForUpdate()
                    ->update(['is_default' => false, 'updated_at' => now()]);
            }

            $template->save();

            Audit::record($creating ? 'core.business.print_template.created' : 'core.business.print_template.updated', $template,
                summary: __('print_templates.audit.'.($creating ? 'created' : 'updated'), ['name' => $template->name], 'bn'),
                changes: $creating ? [] : self::changes($before, $template),
                business: $business);

            return $template;
        });

        if ($removeLogo) {
            PrintLogo::remove($template);
        }

        if ($logo !== null) {
            PrintLogo::store($template, $logo, $business);
        }

        return $template->refresh();
    }

    /** Fields that changed: [field => [old, new]]. */
    private static function changes(array $before, PrintTemplate $template): array
    {
        $changes = [];

        foreach ($before as $field => $old) {
            $new = $template->getAttribute($field);

            if ($old != $new) {
                $changes[$field] = [$old, $new];
            }
        }

        return $changes;
    }

    public static function delete(Business $business, PrintTemplate $template): void
    {
        $path = $template->logo_path;
        $name = $template->name;

        DB::transaction(function () use ($business, $template, $name) {
            Audit::record('core.business.print_template.deleted', $template,
                summary: __('print_templates.audit.deleted', ['name' => $name], 'bn'), business: $business);
            $template->delete();
        });

        if ($path) {
            PrintLogo::disk()->delete($path);
        }
    }
}
