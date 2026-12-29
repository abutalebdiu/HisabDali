<?php

namespace App\Modules\EduDays\Controllers;

use App\Models\Business;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\Lessons;
use App\Modules\EduDays\Support\DayException;
use App\Modules\EduDays\Support\DaySettings;
use App\Modules\EduMessages\Support\EduMessageException;
use App\Modules\EduStudents\Support\Houses;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** M74.03, M75.03 What the pages of lessons share. The house comes from the route (its defaults), never from the request. Added by hand (batch 44). */
trait DayPages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    private static function house(): string
    {
        $house = (string) (request()->route()?->defaults['house'] ?? '');
        Houses::get($house);

        return $house;
    }

    private static function may(string $ending): bool
    {
        return Access::allows(Houses::key(self::house(), $ending));
    }

    /** Older days: who runs the batches of a centre, or the tutor himself. */
    private static function late(): bool
    {
        return self::house() === Houses::COACHING ? self::may('batch.manage') : self::may('student.manage');
    }

    /** Does it, or goes back with the words of a refusal. @param Closure(): mixed $do */
    private function doing(Closure $do): mixed
    {
        try {
            return $do();
        } catch (DayException|EduMessageException $e) {
            $words = $e instanceof DayException ? $e->userMessage(self::house()) : $e->userMessage();

            return back()->withInput()->withErrors([$e->field => $words])->with('error', $words);
        }
    }

    /** A day out of the address, also in Bangla digits; today when it is none. */
    private static function dayOf(Request $request, string $key = 'day'): string
    {
        $typed = self::typed($request, $key);

        return preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $typed, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $typed : Lessons::today();
    }

    /** "17:00", or '' when it is none. */
    private static function timeOf(Request $request, string $key): string
    {
        $typed = self::typed($request, $key);

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $typed) === 1 ? $typed : '';
    }

    /** "2027-01": never ahead of this month, not further back than the setting. */
    private static function monthOf(Request $request): string
    {
        $typed = substr(self::typed($request, 'month'), 0, 7);
        $now = CarbonImmutable::parse(Lessons::today())->startOfMonth();

        return preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $typed) === 1 && $typed <= $now->format('Y-m') && $typed >= $now->subMonths(DaySettings::get('months_back'))->format('Y-m') ? $typed : $now->format('Y-m');
    }

    private static function typed(Request $request, string $key): string
    {
        $typed = $request->query($key);

        return is_string($typed) ? trim((string) BanglaInput::digits($typed)) : '';
    }

    /** Batches (places of a tutor) that ran in a month or run now, by name. @return Collection<int, EduBatch> */
    private static function batches(?string $month = null): Collection
    {
        $first = ($month ?? substr(Lessons::today(), 0, 7)).'-01';

        return Batches::query(self::business(), self::house())->whereIn('edu_batches.state', [EduBatch::RUNNING, EduBatch::FINISHED])->where(fn ($q) => $q->whereNull('closed_on')->orWhere('closed_on', '>=', $first))
            ->where('starts_on', '<=', CarbonImmutable::parse($first)->endOfMonth()->toDateString())->get()->sortBy(fn (EduBatch $b) => mb_strtolower($b->name()))->values();
    }

    /** The batch of the address, or the first one; another business's is a 404. @param Collection<int, EduBatch> $batches */
    private static function chosen(Request $request, Collection $batches): ?EduBatch
    {
        $id = self::typed($request, 'group');

        return $id === '' ? $batches->first() : ($batches->first(fn (EduBatch $b) => (string) $b->group_id === strtolower($id)) ?? Batches::ofGroup(self::business(), $id, self::house()) ?? abort(404));
    }
}
