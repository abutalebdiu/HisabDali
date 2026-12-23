<?php

namespace App\Modules\ConLabour\Controllers;

use App\Models\Business;
use App\Modules\ConLabour\Support\LabourException;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\ConProjects\Support\Projects;
use App\Modules\Labour\Models\Attendance;
use App\Modules\Labour\Support\LabourSettings;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** What the pages of M45.03 share: only sites the member may see, and going back with the words of a refusal. Added by hand (batch 28). */
trait LabourPages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** @param Closure(): mixed $do */
    private function doing(Closure $do, string $back): mixed
    {
        try {
            return $do();
        } catch (LabourException|PostingException|VoucherException $e) {
            [$field, $words] = $e instanceof LabourException ? [$e->field, $e->userMessage()] : ['labour', (string) Vouchers::message($e)];

            return redirect()->to($back)->withInput()->withErrors([$field => $words])->with('labour_refused', $e instanceof LabourException ? $e->reason : null);
        }
    }

    /** A site the member may see, else 404. */
    private function project(mixed $id): ConProject
    {
        abort_unless(is_string($id) && Str::isUuid($id), 404);

        return Projects::seen(self::business())->with(['party', 'operation'])->findOrFail($id);
    }

    /** The site of a filter, or null when none is chosen. */
    private function chosen(Request $request, string $key = 'project'): ?ConProject
    {
        $id = $request->query($key);

        return is_string($id) && Str::isUuid($id) ? Projects::seen(self::business())->with('party')->find($id) : null;
    }

    /** The site of a row of attendance, else 404: also for rows of a farm. */
    private function siteOf(Attendance $row): ConProject
    {
        return Projects::seen(self::business())->with(['party', 'operation'])->where('con_projects.operation_id', $row->operation_id)->firstOrFail();
    }

    /** Does the member see all sites, or with the setting only his own? */
    private function everySite(): bool
    {
        return Projects::seen(self::business())->count() === ConProject::query()->count();
    }

    /** Operation ids of the sites the member may see, or of the one chosen. @return list<string> */
    private function operations(?ConProject $project = null): array
    {
        return $project !== null ? [(string) $project->operation_id] : Projects::seen(self::business())->pluck('con_projects.operation_id')->map(strval(...))->all();
    }

    /** From and until, at first this week (Saturday to today). @return array{0: string, 1: string} */
    private function days(Request $request): array
    {
        $today = Carbon::now('Asia/Dhaka');
        $one = function (string $key) use ($request): ?string {
            $v = is_string($request->query($key)) ? $request->query($key) : '';

            return preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $v, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $v : null;
        };
        $from = $one('from') ?? $today->copy()->startOfWeek((int) LabourSettings::get('week_starts_on'))->toDateString();
        $to = $one('to') ?? $today->toDateString();

        return $from <= $to ? [$from, $to] : [$to, $from];
    }
}
