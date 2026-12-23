<?php

namespace App\Modules\ServiceBooks\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBooks\Models\JobBook;
use App\Modules\ServiceBooks\Requests\JobExpenseRequest;
use App\Modules\ServiceBooks\Support\JobBooks;
use App\Modules\ServiceBooks\Support\ServiceMoney;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/** M81.11 /panel/service_jobs: the list of job cards; on the page of a booking a cost of the job, and "try again" for what is not in the books. Added by hand (batch 23). */
class JobCardController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $state = in_array($request->query('state'), JobBook::STATES, true) ? (string) $request->query('state') : null;
        $q = is_string($request->query('q')) ? BanglaInput::digits(mb_substr($request->query('q'), 0, 60)) : null;
        $jobs = ServiceMoney::jobs($business, ['state' => $state, 'q' => $q]);

        return view('service_books::cards.index', [
            'jobs' => $jobs, 'state' => $state, 'q' => $q,
            'results' => ServiceMoney::results($business, collect($jobs->items())->pluck('operation_id')),
            'shares' => ServiceMoney::shares($business, collect($jobs->items())->pluck('service_booking_id')),
        ]);
    }

    public function again(Request $request, string $number): RedirectResponse
    {
        [$booking] = $this->job($number);
        $choice = ['without_stock' => $request->input('how') === 'without_stock', 'today' => $request->input('how') === 'today'];
        $all = JobBooks::again(CurrentBusiness::get(), $booking, $choice);
        Audit::record('commerce.service.books.again', $booking, summary: __('service_books.audit.again', ['number' => $number], 'bn'), meta: array_filter($choice), business: CurrentBusiness::get());

        return redirect()->to(route('panel.service_bookings.show', $number).'#books')->with($all ? 'success' : 'error', __('service_books.done.'.($all ? 'written' : 'not_yet')));
    }

    public function expense(JobExpenseRequest $request, string $number): RedirectResponse
    {
        [, $book] = $this->job($number);

        try {
            $voucher = CategoryVouchers::record(CurrentBusiness::get(), 'expense', $request->values() + ['operation_id' => (string) $book->operation_id], (string) $request->user()->getKey());
        } catch (Throwable $e) {
            return redirect()->to(route('panel.service_bookings.show', $number).'#books')->withInput()->withErrors(['job_amount' => Vouchers::message($e) ?? throw $e]);
        }

        return redirect()->to(route('panel.service_bookings.show', $number).'#books')->with('success', __('service_books.done.expense', ['amount' => Money::show((int) $voucher->total_paisa), 'number' => $voucher->number]));
    }

    /** @return array{0: ServiceBooking, 1: JobBook} of the open business only */
    private function job(string $number): array
    {
        $booking = ServiceBooking::query()->where('number', $number)->firstOrFail();

        return [$booking, JobBook::query()->where('service_booking_id', $booking->getKey())->where('business_id', CurrentBusiness::id())->whereNotNull('operation_id')->firstOrFail()];
    }
}
