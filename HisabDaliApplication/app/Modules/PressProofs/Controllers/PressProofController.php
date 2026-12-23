<?php

namespace App\Modules\PressProofs\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressProofs\Models\PressProof;
use App\Modules\PressProofs\Requests\ProofAnswerRequest;
use App\Modules\PressProofs\Requests\ProofRequest;
use App\Modules\PressProofs\Support\Proofs;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressRates\Support\PressSettings;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M46.03 Proofs that wait for an answer, and what is written on the page of a job. Added by hand (batch 29). */
class PressProofController extends Controller
{
    private const TABS = [PressProof::WAITING, PressProof::CHANGE];

    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : PressProof::WAITING;
        // "To be changed" only as long as no newer proof was shown.
        $rows = Proofs::open($business, $tab)->when($tab === PressProof::CHANGE, fn ($q) => $q->whereNotExists(fn ($n) => $n->from('press_proofs as newer')->whereColumn('newer.job_id', 'press_proofs.job_id')->whereColumn('newer.no', '>', 'press_proofs.no')->where('newer.state', '<>', PressProof::WITHDRAWN)))
            ->with('job')->paginate((int) PressSettings::get('per_page'))->withQueryString();

        return view('press_proofs::index', ['rows' => $rows, 'tab' => $tab, 'tabs' => self::TABS, 'late' => (int) PressSettings::of($business)['proof_late_days'], 'business' => $business->name]);
    }

    public function store(ProofRequest $request, PressJob $pressJob): RedirectResponse
    {
        return $this->trying($pressJob->getKey(), fn () => __('press_proofs.done.given', ['n' => Proofs::give($pressJob, $request->validated(), (string) $request->user()->getKey())->label()]));
    }

    public function answer(ProofAnswerRequest $request, PressProof $pressProof): RedirectResponse
    {
        return $this->trying($pressProof->job_id, fn () => __('press_proofs.done.'.$request->validated('state'), ['n' => Proofs::answer($pressProof, $request->validated('state'), $request->validated(), (string) $request->user()->getKey())->label()]));
    }

    public function withdraw(Request $request, PressProof $pressProof): RedirectResponse
    {
        $words = is_string($request->input('withdraw_reason')) ? (string) $request->input('withdraw_reason') : null;

        return $this->trying($pressProof->job_id, fn () => __('press_proofs.done.withdrawn', ['n' => Proofs::withdraw($pressProof, $words, (string) $request->user()->getKey())->label()]));
    }

    /** @param Closure(): string $do */
    private function trying(string $jobId, Closure $do): RedirectResponse
    {
        $page = redirect()->to(route('panel.press_jobs.show', $jobId).'#proofs');

        try {
            return $page->with('success', $do());
        } catch (PressException $e) {
            return $page->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }
    }
}
