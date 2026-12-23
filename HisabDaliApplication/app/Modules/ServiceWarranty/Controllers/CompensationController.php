<?php

namespace App\Modules\ServiceWarranty\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\ServiceBookings\Support\BookingException;
use App\Modules\ServiceWarranty\Models\ServiceCompensation;
use App\Modules\ServiceWarranty\Requests\CompensationRequest;
use App\Modules\ServiceWarranty\Support\Compensations;
use App\Modules\ServiceWarranty\Support\WarrantyRules;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M81.13 Sums for buyers: the list (/admin/service_compensations), and the three steps on the page of the complaint. Added by hand (batch 24). */
class CompensationController extends Controller
{
    public function index(Request $request): View
    {
        $state = in_array($request->query('status'), [...ServiceCompensation::STATES, 'all'], true) ? (string) $request->query('status') : ServiceCompensation::DECIDED;
        $of = fn (string $s) => ServiceCompensation::query()->when($s !== 'all', fn ($q) => $q->where('state', $s));

        return view('service_warranty::admin.index', [
            'state' => $state,
            'rows' => $of($state)->with(['complaint', 'booking', 'business'])->orderBy('decided_at', $state === ServiceCompensation::DECIDED ? 'asc' : 'desc')->orderBy('id')->paginate(WarrantyRules::get('per_page'))->withQueryString(),
            'counts' => collect([...ServiceCompensation::STATES, 'all'])->mapWithKeys(fn (string $s) => [$s => $of($s)->count()])->all(),
        ]);
    }

    public function decide(CompensationRequest $request, string $complaint): RedirectResponse
    {
        $row = Complaint::query()->where('number', $complaint)->firstOrFail();

        return $this->act($row, 'decided', fn () => Compensations::decide($row, $request->paisa(), (string) $request->validated('comp_reason'), $request->user('admin')));
    }

    public function paid(CompensationRequest $request, string $compensation): RedirectResponse
    {
        return $this->act($this->complaint($compensation), 'paid', fn () => Compensations::paid($compensation, (string) $request->validated('comp_from'), (string) $request->validated('comp_method'), (string) $request->validated('comp_reference'), $request->user('admin')));
    }

    public function takeBack(CompensationRequest $request, string $compensation): RedirectResponse
    {
        return $this->act($this->complaint($compensation), 'taken_back', fn () => Compensations::takeBack($compensation, (string) $request->validated('comp_why'), $request->user('admin')));
    }

    private function complaint(string $id): Complaint
    {
        return ServiceCompensation::query()->with('complaint')->findOrFail($id)->complaint;
    }

    private function act(Complaint $complaint, string $done, Closure $do): RedirectResponse
    {
        $to = redirect()->route('admin.complaints.show', $complaint->number)->withFragment('comp');

        try {
            $do();
        } catch (BookingException $e) {
            return $to->withInput()->withErrors(['comp' => $e->userMessage()]);
        }

        return $to->with('success', __('service_warranty.done.comp_'.$done));
    }
}
