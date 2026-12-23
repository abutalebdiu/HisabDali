<?php

namespace App\Modules\ServiceJobs\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceJobs\Requests\RefuseQuoteRequest;
use App\Modules\ServiceJobs\Support\JobCodes;
use App\Modules\ServiceJobs\Support\JobException;
use App\Modules\ServiceJobs\Support\Jobs;
use App\Modules\ServiceJobs\Support\Quotes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M81.06, M81.07 The buyer's side of a job that goes on; somebody else's booking is not found (404). Added by hand (batch 23). */
class BuyerJobController extends Controller
{
    public function code(Request $request, string $number, string $kind): RedirectResponse
    {
        return $this->act($number, 'code', fn () => JobCodes::again($request->user(), $number, $kind));
    }

    public function noShow(Request $request, string $number): RedirectResponse
    {
        return $this->act($number, 'no_show', fn () => Jobs::noShow($request->user(), $number));
    }

    public function approve(Request $request, string $number, string $quote): RedirectResponse
    {
        return $this->act($number, 'quote_yes', fn () => Quotes::approve($request->user(), $number, $quote));
    }

    public function refuse(RefuseQuoteRequest $request, string $number, string $quote): RedirectResponse
    {
        return $this->act($number, 'quote_no', fn () => Quotes::refuse($request->user(), $number, $quote, $request->validated('why')));
    }

    private function act(string $number, string $done, callable $do): RedirectResponse
    {
        $back = redirect()->route('services.booking', $number);

        try {
            $do();
        } catch (JobException|BookingException $e) {
            return $back->withErrors([$e->field => $e->userMessage()]);
        }

        return $back->with('status', __('service_job.done.'.$done));
    }
}
