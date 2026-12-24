<?php

namespace App\Modules\CoopSavings\Controllers;

use App\Models\Business;
use App\Modules\CoopMembers\Support\CoopException;
use App\Modules\CoopMembers\Support\Groups;
use App\Modules\CoopMembers\Support\Members;
use App\Modules\CoopSavings\Models\CoopSavingBack;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Parties\Models\Party;
use App\Modules\RegularDues\Support\DuesException;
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

/** What the pages of M49.02 share. Added by hand (batch 30). */
trait SavingPages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** Back with the words of a refusal; $ask says which box the page has to show then. @param Closure(): RedirectResponse $do */
    private function doing(Closure $do, string $back): RedirectResponse
    {
        try {
            return $do();
        } catch (CoopException|DuesException|PostingException|VoucherException $e) {
            [$field, $words] = match (true) {
                $e instanceof CoopException, $e instanceof DuesException => [$e->field, $e->userMessage()],
                default => ['form', (string) Vouchers::message($e)],
            };

            return redirect()->to($back)->withInput()->withErrors([$field => $words]);
        }
    }

    /** Somebody who is or was a member of the open business, else 404. */
    private function member(mixed $id): Party
    {
        return Members::find(self::business(), is_string($id) ? $id : null) ?? abort(404);
    }

    /** group and q of a list. @return array{0: ?string, 1: string} */
    private function filter(Request $request): array
    {
        $group = $request->input('group');
        $group = is_string($group) && ($group === 'none' || Str::isUuid($group)) ? $group : null;

        return [$group, mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60)];
    }

    /** A day of the address, not later than today; today when it is none. */
    private function day(Request $request): string
    {
        $today = now('Asia/Dhaka')->toDateString();
        $day = (string) BanglaInput::digits(is_string($request->query('day')) ? $request->query('day') : '');

        return preg_match('/^20\d\d-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) && $day <= $today ? $day : $today;
    }

    /** @return array<string, mixed> what the list pages need */
    private function page(string $at): array
    {
        return ['at' => $at, 'groups' => Groups::options(self::business()), 'may' => ['record' => Access::allows('community.association.saving.record'), 'manage' => Access::allows('community.association.saving.manage')],
            'waiting' => CoopSavingBack::query()->where('state', CoopSavingBack::WAITING)->count()];
    }

    private static function mayUndo(): bool
    {
        return Access::allows('community.association.saving.manage') && (VoucherAccess::isOwner() || ! VoucherAccess::ownerOnlyReverse());
    }
}
