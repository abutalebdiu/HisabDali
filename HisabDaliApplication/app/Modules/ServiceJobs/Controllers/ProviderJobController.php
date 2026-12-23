<?php

namespace App\Modules\ServiceJobs\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceJobs\Requests\AbsentRequest;
use App\Modules\ServiceJobs\Requests\ProofRequest;
use App\Modules\ServiceJobs\Requests\QuoteRequest;
use App\Modules\ServiceJobs\Support\JobException;
use App\Modules\ServiceJobs\Support\Jobs;
use App\Modules\ServiceJobs\Support\Quotes;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M81.06, M81.07 The buttons of the provider's people on a job (commerce.service.job.work). A booking of another business is not found (404). Added by hand (batch 23). */
class ProviderJobController extends Controller
{
    public function depart(Request $request, string $number): RedirectResponse
    {
        return $this->act($number, 'depart', fn (string $id) => Jobs::depart($id, $number, $request->user()));
    }

    public function start(ProofRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'start', fn (string $id) => Jobs::start($id, $number, $request->user(), $request->proof()));
    }

    public function finish(ProofRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'finish', fn (string $id) => Jobs::finish($id, $number, $request->user(), $request->proof()));
    }

    public function absent(AbsentRequest $request, string $number): RedirectResponse
    {
        return $this->act($number, 'absent', fn (string $id) => Jobs::absent($id, $number, $request->user(), (string) $request->validated('absent')));
    }

    /** Every button of the form comes here: the last one sends, the others only fill in rows and show the page again. */
    public function quote(QuoteRequest $request, string $number): RedirectResponse
    {
        if ($request->isDraft()) {
            return redirect()->route('panel.service_bookings.show', $number)->withFragment('quote')->withInput($request->draft());
        }

        return $this->act($number, 'quote_sent', fn (string $id) => Quotes::send($id, $number, $request->user(), $request->lines(), $request->validated('quote_note'), (string) $request->validated('form_key')), 'quote');
    }

    public function takeBack(Request $request, string $number, string $quote): RedirectResponse
    {
        return $this->act($number, 'quote_back', fn (string $id) => Quotes::takeBack($id, $number, $request->user(), $quote));
    }

    private function act(string $number, string $done, callable $do, string $part = 'job'): RedirectResponse
    {
        $back = redirect()->route('panel.service_bookings.show', $number);

        try {
            $do((string) CurrentBusiness::get()->getKey());
        } catch (JobException|BookingException $e) {
            return $back->withFragment($part)->withErrors([$e->field => $e->userMessage()])->withInput(request()->except('code'));
        }

        return $back->with('success', __('service_job.done.'.$done));
    }
}
