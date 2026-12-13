<?php

namespace App\Modules\Breaches\Support;

use App\Models\User;
use App\Modules\Breaches\Models\BreachIncident;
use App\Modules\Breaches\Models\BreachIncidentSubject;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * M26.08 The report for the authority (workflow step 8, FR-M26.08-13).
 * Added by hand.
 *
 * STAND-IN for the PDF: the platform has no PDF library (no vendor
 * installs in this batch). The report is one printable HTML page in Bangla
 * and English (the browser's "Print → Save as PDF" makes the PDF), stored
 * on the private disk under breaches/<id>/ as the incident's attachment and
 * served only with admin.breach.view. It holds no personal data of
 * subjects: the reference, times, categories, systems, counts,
 * containment steps, the notice's general text and the platform's contact.
 */
final class BreachReport
{
    public static function generate(BreachIncident $incident, User $actor): string
    {
        $html = view('breaches::breaches.report', self::data($incident))->render();
        $path = trim((string) BreachSettings::get('folder'), '/').'/'.$incident->getKey().'/report_'.$incident->ref.'_'.now()->timezone('Asia/Dhaka')->format('Ymd-Hi').'.html';
        $disk = Storage::disk((string) BreachSettings::get('disk'));
        $old = $incident->report_path;
        $disk->put($path, $html);

        DB::transaction(function () use ($incident, $path, $actor) {
            BreachIncident::query()->whereKey($incident->getKey())->update(['report_path' => $path, 'report_generated_at' => now()]);
            Breaches::event($incident, 'report_generated', $actor, null, ['file' => basename($path)]);
            Audit::record('admin.breach.report_generated', $incident, summary: __('breaches.audit.report_generated', ['ref' => $incident->ref], 'bn'),
                meta: ['ref' => $incident->ref], business: false, actor: $actor);
        });

        // The older copy stays in the event history by name; only the newest file is kept.
        if ($old && $old !== $path) {
            $disk->delete($old);
        }

        return $path;
    }

    /** Everything the page shows: counts and labels only. */
    public static function data(BreachIncident $incident): array
    {
        $types = BreachIncidentSubject::query()->where('incident_id', $incident->getKey())
            ->selectRaw('subject_type, count(*) as n')->groupBy('subject_type')->pluck('n', 'subject_type')->map(fn ($n) => (int) $n)->all();

        return [
            'incident' => $incident,
            'subjects' => $types,
            'notices' => BreachNotices::counts($incident),
            'actions' => $incident->events()->whereIn('kind', ['action', 'contained'])->get(),
            'support' => BreachMessenger::supportPhone(),
            'generatedAt' => now(),
        ];
    }
}
