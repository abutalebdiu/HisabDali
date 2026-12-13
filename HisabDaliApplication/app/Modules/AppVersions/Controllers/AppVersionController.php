<?php

namespace App\Modules\AppVersions\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AppVersions\Models\AppRelease;
use App\Modules\AppVersions\Models\AppVersion;
use App\Modules\AppVersions\Requests\AppVersionRequest;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Added by hand: M25.07 thresholds of one platform (PG-D17): minimum build
 * that may send entries, minimum supported build, latest build, the
 * force-update message and the store link. Every save needs a reason and is
 * audited as admin.app_version.updated with the values before and after
 * (FR-M25.07-10). URL /admin/app-versions/platform/{android|ios|web}/edit.
 *
 * Not built yet: the impact preview of BR-M25.07-02 (how many phones seen in
 * the last 30 days are below each new threshold) needs user_devices (M01.02).
 */
class AppVersionController extends Controller
{
    public function edit(string $platform): View
    {
        abort_unless(in_array($platform, AppRelease::PLATFORMS, true), 404);

        $row = AppVersion::forPlatform($platform);
        $latest = AppRelease::latestLive($platform);

        if (! $row->exists && $latest) {
            $row->latest_build = $latest->build;
        }

        return view('app_versions::app_versions.platform', [
            'platform' => $platform,
            'row' => $row,
            'latest' => $latest,
        ]);
    }

    public function update(AppVersionRequest $request, string $platform): RedirectResponse
    {
        abort_unless(in_array($platform, AppRelease::PLATFORMS, true), 404);

        $row = DB::transaction(function () use ($request, $platform) {
            $row = AppVersion::query()->where('platform', $platform)->lockForUpdate()->first() ?? AppVersion::forPlatform($platform);
            $before = $row->exists ? $row->only(AppVersion::TRACKED) : [];

            $row->fill($request->values());
            $row->platform = $platform;
            $row->save();

            Audit::record('admin.app_version.updated', $row,
                summary: __('app_versions.saved', $this->numbers($row), 'bn'),
                changes: Audit::compare($before, $row->only(AppVersion::TRACKED)),
                meta: ['reason' => $request->validated('reason')],
                business: false);

            return $row;
        });

        return redirect()
            ->route('admin.app_versions.index', ['show' => $platform])
            ->with('success', __('app_versions.saved', $this->numbers($row)));
    }

    /** @return array{platform: string, min: string, push: string, latest: string} */
    private function numbers(AppVersion $row): array
    {
        return [
            'platform' => $row->label(),
            'min' => Display::number($row->min_supported_build),
            'push' => Display::number($row->min_push_build),
            'latest' => Display::number($row->latest_build),
        ];
    }
}
