<?php

namespace App\Modules\EduFees\Controllers;

use App\Models\Business;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\EduException;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** What the pages of the fees share. The house comes from the route (its defaults), never from the request; every id is looked up in the open business and that house. Added by hand (batch 43). */
trait FeePages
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

    /** to('fees.take', $party), to('fee_heads.index') */
    private static function to(string $page, mixed $with = []): string
    {
        return Houses::route(self::house(), $page, $with);
    }

    private static function may(string $ending): bool
    {
        return Access::allows(Houses::key(self::house(), $ending));
    }

    /** A page with what every one of them needs: $house, $school, $to, $w (words, also those of the house), $may, $who (the name for who may see students, else class and roll). @param array<string, mixed> $data */
    private static function page(string $view, string $at, array $data = []): View
    {
        return view('edu_fees::'.$view, $data + ['at' => $at, 'house' => self::house(), 'school' => self::house() === Houses::SCHOOL, 'to' => self::to(...), 'w' => fn (string $k, array $v = []) => Houses::say(self::house(), $k, $v), 'who' => self::who(...),
            'may' => ['take' => self::may('fee.take'), 'manage' => self::may('fee.manage'), 'students' => self::may('student.view')]]);
    }

    private static function who(EduStudent $student): string
    {
        return self::may('student.view') ? $student->label() : $student->plain();
    }

    private static function student(string $id): EduStudent
    {
        return Students::find(self::business(), self::house(), $id) ?? abort(404);
    }

    /** Does it, or goes back to the form with the words of a refusal. @param Closure(): RedirectResponse $do */
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (EduException $e) {
            return back()->withInput()->withErrors([$e->field => $e->userMessage(self::house())]);
        } catch (PostingException|VoucherException $e) {
            return back()->withInput()->withErrors([$e instanceof VoucherException && $e->field() === 'reason' ? 'reason' : 'form' => (string) Vouchers::message($e)]);
        }
    }

    /** May a receipt be taken back here, and does the business not keep that for its owner? */
    private static function mayUndo(): bool
    {
        return self::may('fee.manage') && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse());
    }

    private static function asked(Request $request, string $key): ?string
    {
        return is_string($request->query($key)) && Str::isUuid($request->query($key)) ? strtolower((string) $request->query($key)) : null;
    }

    private static function words(Request $request): string
    {
        return mb_substr(trim((string) BanglaInput::digits(is_string($request->input('q')) ? $request->input('q') : '')), 0, 60);
    }

    /** A month of the address as its first day; this month when it is none. */
    private static function monthAsked(Request $request): string
    {
        $m = (string) BanglaInput::digits(is_string($request->query('month')) ? $request->query('month') : '');

        return preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $m) === 1 ? $m.'-01' : Charges::thisMonth();
    }
}
