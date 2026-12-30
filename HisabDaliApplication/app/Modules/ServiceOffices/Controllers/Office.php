<?php

namespace App\Modules\ServiceOffices\Controllers;

use App\Modules\BuyerEntries\Support\BuyerEntryException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\ServiceBills\Support\BillException;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceJobs\Support\JobException;
use App\Modules\ServiceOffices\Models\OfficePerson;
use App\Modules\ServiceOffices\Models\ServiceOffice;
use App\Modules\ServiceOffices\Support\OfficeException;
use App\Modules\ServiceOffices\Support\OfficeRules;
use App\Modules\Vouchers\Support\VoucherException;
use App\Modules\Vouchers\Support\Vouchers;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** M81.16 What the pages of an office share: whose office it is (404 for everybody else, 403 without the right), and a refusal as words on the page. Added by hand (batch 48). */
trait Office
{
    /** @param string|null $right one of several with a comma @return array{0: ServiceOffice, 1: OfficePerson} */
    private function office(Request $request, string $officeId, ?string $right = null): array
    {
        $person = OfficeRules::person((string) $request->user()->getKey(), $officeId) ?? abort(404);
        abort_unless($right === null || collect(explode(',', $right))->contains(fn (string $r) => $person->may($r)), 403);
        $office = ServiceOffice::query()->findOrFail($officeId);
        // The menu of the office on every page of it.
        view()->share(['office' => $office, 'me' => $person]);

        return [$office, $person];
    }

    /** @param Closure(): mixed $do what it gives back is not used @param Closure(mixed): RedirectResponse|string $to */
    private function act(Closure $do, string $done, Closure|string $to, ?string $failTo = null): RedirectResponse
    {
        try {
            $made = $do();
        } catch (OfficeException|BookingException|JobException|BillException|BuyerEntryException $e) {
            $field = $e instanceof BuyerEntryException ? 'office' : $e->field;

            return redirect()->to($failTo ?? (is_string($to) ? $to : url()->previous()))->withInput()->withErrors([$field => $e->userMessage()]);
        } catch (VoucherException|PostingException $e) {
            // The own books of the office say no.
            return redirect()->to($failTo ?? (is_string($to) ? $to : url()->previous()))->withInput()->withErrors(['office' => (string) Vouchers::message($e)]);
        }

        return ($to instanceof Closure ? $to($made) : redirect()->to($to))->with('status', $done);
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, array $data = []): Response
    {
        return response()->view('service_offices::site.'.$view, $data)->header('Cache-Control', 'no-store, private');
    }
}
