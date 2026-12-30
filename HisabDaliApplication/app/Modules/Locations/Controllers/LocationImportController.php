<?php

namespace App\Modules\Locations\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Division;
use App\Modules\Locations\Models\LocationImport;
use App\Modules\Locations\Requests\LocationImportRequest;
use App\Modules\Locations\Support\Import\ImportException;
use App\Modules\Locations\Support\Import\ImportLevels;
use App\Modules\Locations\Support\Import\PlaceImports;
use App\Modules\Locations\Support\Levels;
use App\Modules\Locations\Support\PlaceTwins;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M03.05 Import of places at /admin/location_imports (PG-D06 "Import"):
 * upload, look at the comparison, apply or cancel, and what was brought in
 * before. Written by hand: a process, not a list with a form (batch 50).
 */
class LocationImportController extends Controller
{
    public function index(Request $request): View
    {
        return view('locations::imports.index', [
            'imports' => LocationImport::query()->with(['uploader', 'applier'])->latest()->latest('id')->paginate(PlaceImports::rule('per_page')),
        ]);
    }

    public function create(Request $request): View
    {
        $place = null;

        // From the page of a place: "bring a list for this place".
        if (preg_match('/^(upazila|union):([0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})$/i', (string) $request->query('scope'), $m) === 1) {
            $place = Levels::model($m[1])::query()->active()->find($m[2]);
        }

        return view('locations::imports.create', [
            'divisions' => Division::query()->active()->ordered()->with(['districts' => fn ($q) => $q->active()->ordered()])->get(),
            'place' => $place,
            'level' => array_key_exists((string) $request->query('level'), ImportLevels::ALL) ? (string) $request->query('level') : null,
            'serverMb' => self::serverLimit(),
        ]);
    }

    public function store(LocationImportRequest $request): RedirectResponse
    {
        try {
            $file = $request->file('file');
            $import = PlaceImports::upload($request->upload(), $file->getRealPath(), $file->getClientOriginalName(), Auth::guard('admin')->user());
        } catch (ImportException $e) {
            return back()->withInput($request->except('file'))->withErrors(['file' => $e->getMessage()]);
        }

        PlaceImports::queueCompare($import);

        return redirect()->route('admin.location_imports.show', $import->getKey());
    }

    public function show(string $id): View
    {
        $import = LocationImport::query()->with(['uploader', 'applier'])->findOrFail($id);

        return view('locations::imports.show', ['import' => $import, 'scope' => $import->scopePlace(), 'twins' => $import->level_type === 'upazila' && $import->status !== 'cancelled' ? PlaceTwins::pairs($import->scope_level === 'district' ? $import->scope_location_id : null) : collect()]);
    }

    public function apply(Request $request, string $id): RedirectResponse
    {
        $import = LocationImport::query()->findOrFail($id);

        try {
            PlaceImports::startApply($import, Auth::guard('admin')->user(), $request->boolean('swaps'));
        } catch (ImportException $e) {
            return redirect()->route('admin.location_imports.show', $id)->with('error', $e->getMessage());
        }

        PlaceImports::queueApply($import);

        return redirect()->route('admin.location_imports.show', $id);
    }

    public function cancel(string $id): RedirectResponse
    {
        try {
            PlaceImports::cancel(LocationImport::query()->findOrFail($id));
        } catch (ImportException $e) {
            return redirect()->route('admin.location_imports.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.location_imports.show', $id)->with('success', __('location_imports.msg.cancelled'));
    }

    /** The file as it came, the difference or the errors. */
    public function file(string $id, string $what): StreamedResponse
    {
        $import = LocationImport::query()->findOrFail($id);
        $path = $import->getAttribute($what.'_path');
        abort_if($path === null || ! PlaceImports::disk()->exists($path), 404);

        return PlaceImports::disk()->download($path, 'places-'.$import->level_type.'-'.$what.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function sample(string $level): StreamedResponse
    {
        $lines = ImportLevels::SAMPLES[$level] ?? abort(404);

        return response()->streamDownload(function () use ($lines) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ([ImportLevels::COLUMNS, ...$lines] as $line) {
                \App\Support\Csv::put($out, $line, ',', '"', '');
            }
            fclose($out);
        }, 'sample-'.$level.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** What this server lets through in one upload, in MB. */
    private static function serverLimit(): float
    {
        $mb = fn (string $v) => match (strtolower(substr(trim($v), -1))) {
            'g' => (float) $v * 1024, 'm' => (float) $v, 'k' => (float) $v / 1024, default => (float) $v / 1048576,
        };
        $limits = array_filter([$mb((string) ini_get('upload_max_filesize')), $mb((string) ini_get('post_max_size'))]);

        return round(min([...$limits, PlaceImports::rule('max_kb') / 1024]), 1);
    }
}
