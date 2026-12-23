<?php

namespace App\Modules\PressDeliveries\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PressDeliveries\Models\PressDelivery;
use App\Modules\PressDeliveries\Requests\DeliveryRequest;
use App\Modules\PressDeliveries\Support\Deliveries;
use App\Modules\PressDeliveries\Support\DeliveryBoard;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M46.03 What has to go out, what went out, the slip without prices. Added by hand (batch 29). */
class PressDeliveryController extends Controller
{
    public function index(Request $request): View
    {
        $words = mb_substr(trim(is_string($request->query('q')) ? $request->query('q') : ''), 0, 60);

        return view('press_deliveries::index', ['words' => $words] + ($words === '' ? DeliveryBoard::of(CurrentBusiness::get()) : DeliveryBoard::search(CurrentBusiness::get(), $words)));
    }

    public function store(DeliveryRequest $request, PressJob $pressJob): RedirectResponse
    {
        return $this->trying($pressJob->getKey(), fn () => __('press_deliveries.done.given', ['n' => Deliveries::make(CurrentBusiness::get(), $pressJob, $request->validated(), (string) $request->user()->getKey(), Access::allows('service.press.estimate.view'))->label()]));
    }

    public function takeBack(Request $request, PressDelivery $pressDelivery): RedirectResponse
    {
        $reason = is_string($request->input('back_reason')) ? (string) $request->input('back_reason') : null;

        return $this->trying($pressDelivery->job_id, fn () => __('press_deliveries.done.back', ['n' => Deliveries::takeBack(CurrentBusiness::get(), $pressDelivery, $reason, (string) $request->user()->getKey())->label()]));
    }

    /** The slip that goes with the pieces: never a price and no mobile of the customer. */
    public function slip(Request $request, PressDelivery $pressDelivery): View
    {
        $layout = PrintLayout::for(CurrentBusiness::get(), 'challan', paper: $request->query('paper') === 'a4' ? 'a4' : 'a5');
        $before = Deliveries::query(CurrentBusiness::get())->where('job_id', $pressDelivery->job_id)->whereNull('cancelled_at')->where('serial', '<', $pressDelivery->serial)->sum('pieces');

        return view('press_deliveries::print.slip', ['layout' => $layout, 'delivery' => $pressDelivery->load('job.operation'), 'before' => (int) $before, 'title' => __('press_deliveries.slip.title', [], $layout['language']), 'docNumber' => PrintLayout::num($layout, $pressDelivery->serial), 'docDate' => PrintLayout::num($layout, $pressDelivery->given_on->format('d-m-Y'))]);
    }

    /** @param Closure(): string $do */
    private function trying(string $jobId, Closure $do): RedirectResponse
    {
        $page = redirect()->to(route('panel.press_jobs.show', $jobId).'#delivery');

        try {
            return $page->with('success', $do());
        } catch (PressException $e) {
            $field = $e->field === 'reason' ? 'back_reason' : $e->field;

            return $page->withInput()->withErrors([$field => $e->userMessage()])->with('error', $e->userMessage());
        }
    }
}
