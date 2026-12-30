<?php

namespace App\Modules\GarageJobs\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\GarageBills\Support\JobMoney;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageJobs\Requests\GarageJobRequest;
use App\Modules\GarageJobs\Requests\GarageJobSettingsRequest;
use App\Modules\GarageJobs\Requests\GarageJobStepRequest;
use App\Modules\GarageJobs\Support\Board;
use App\Modules\GarageJobs\Support\Consents;
use App\Modules\GarageJobs\Support\Jobs;
use App\Modules\GarageJobs\Support\Lines;
use App\Modules\GarageJobs\Support\Settings;
use App\Modules\GarageJobs\Support\Steps;
use App\Modules\GarageJobs\Support\Words;
use App\Modules\GarageJobs\Support\Works;
use App\Modules\GarageMechanics\Support\Hands;
use App\Modules\GarageReminders\Support\Consents as SmsConsents;
use App\Modules\GarageVehicles\Controllers\Refuses;
use App\Modules\GarageVehicles\Support\Vehicles;
use App\Modules\GarageWarranties\Support\Comebacks;
use App\Modules\Parties\Models\Party;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M84.02 Job cards of a garage (/panel/garage_jobs): the board, a new card, one card with its problems, lines, yes and steps, the slip, the estimate, the rules. Written by hand: a card is a process, not a list with a form. Added by hand (batch 47). */
class GarageJobController extends Controller
{
    use Refuses;

    public const TABS = ['open', 'ready', 'today', 'delivered', 'cancelled'];

    /** ?tab=…, ?step=… (open ones), ?q=… */
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $words = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'open';
        $step = $tab === 'open' && in_array($request->query('step'), GarageJob::WORK, true) ? (string) $request->query('step') : null;
        $now = CarbonImmutable::now('Asia/Dhaka');
        $query = $words !== '' ? Jobs::search($business, $words)->orderByDesc('serial') : match ($tab) {
            'open' => Board::query($business)->when($step, fn ($q) => $q->where('step', $step)),
            'ready' => Jobs::query($business)->where('state', GarageJob::READY)->orderBy('ready_at')->orderBy('serial'),
            'today' => Jobs::query($business)->whereBetween('taken_at', [$now->startOfDay()->utc(), $now->endOfDay()->utc()])->orderByDesc('serial'),
            default => Jobs::query($business)->where('state', $tab)->orderByDesc('serial'),
        };

        return view('garage_jobs::index', ['jobs' => $query->with(['vehicle', 'party', 'problems'])->paginate((int) Settings::get('per_page'))->withQueryString(), 'words' => $words, 'tab' => $tab, 'tabs' => self::TABS, 'step' => $step, 'steps' => Board::steps($business), 'late' => Board::late($business)]);
    }

    /** ?vehicle=… one that is there, ?q=… to look for one, ?party=… the customer of a new one, ?again=… a card whose work came back */
    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $again = old('parent_id', $request->query('again'));
        $parent = Str::isUuid($again) ? Jobs::query($business)->where('state', GarageJob::DELIVERED)->with('vehicle.party')->find($again) : null;
        $id = old('vehicle_id', $request->query('vehicle'));
        $vehicle = $parent?->vehicle ?? (is_string($id) ? Vehicles::find($business, $id) : null);
        $words = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $party = old('party_id', $request->query('party'));

        return view('garage_jobs::create', [
            'parent' => $parent, 'vehicle' => $vehicle, 'words' => $words, 'found' => $words === '' ? null : Vehicles::search($business, $words), 'party' => $vehicle === null && Str::isUuid($party) ? Party::query()->where('status', Party::ACTIVE)->find($party) : null,
            'models' => $vehicle === null ? Vehicles::models($business) : [], 'last' => $vehicle === null ? null : Vehicles::lastReading($vehicle), 'here' => $vehicle === null ? null : $vehicle->jobs()->whereIn('state', GarageJob::OPEN)->first(),
            'works' => Works::of($business, $vehicle?->kind), 'key' => is_string(old('form_key')) ? old('form_key') : (string) Str::uuid(),
        ]);
    }

    public function store(GarageJobRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $business = CurrentBusiness::get();
            $userId = (string) $request->user()->getKey();
            $job = Jobs::open($business, $request->validated(), $userId);
            // Asked once, kept with the customer.
            $request->boolean('sms_ok') && SmsConsents::set($business, (string) $job->party_id, true, $userId);

            return redirect()->route('panel.garage_jobs.show', $job)->with('success', __('garage_jobs.done.created', ['n' => $job->number()]));
        });
    }

    public function show(GarageJob $garageJob): View
    {
        $business = CurrentBusiness::get();
        $job = $garageJob->load(['operation', 'vehicle', 'party', 'problems', 'consents', 'moves.maker:id,name', 'earlier', 'again', 'creator:id,name']);
        $all = Lines::of($job, true);
        $lines = $all->filter(fn (GarageJobLine $l) => $l->stands())->values();
        $free = Comebacks::freeIds($job);
        $sums = Lines::pays($job, $business, $lines, $free);
        $asks = $job->isOpen() && Consents::missing($job, null, $business);
        $change = Access::allows('service.garage.job.record') && Lines::canChange($job) && JobMoney::standing($job) === null;
        $items = $lines->pluck('item_id')->filter()->unique()->map(strval(...))->values()->all();

        return view('garage_jobs::show', [
            'job' => $job, 'lines' => $lines, 'dropped' => $all->reject(fn (GarageJobLine $l) => $l->stands())->values(), 'sums' => $sums, 'free' => $free, 'asks' => $asks, 'limit' => $asks ? Consents::limit($job, $business) : null, 'change' => $change,
            'works' => $change ? Works::of($business, $job->vehicle?->kind) : collect(), 'goods' => $change ? Lines::options($business, true) : [], 'stock' => $change ? Lines::inStock($business, $items) : [],
            'hands' => Hands::of($lines->map(fn (GarageJobLine $l) => (string) $l->getKey())->all()), 'needsBill' => $job->step === GarageJob::READY && Jobs::needsBill($job), 'text' => Words::of($business, $job, $lines, $asks, $free), 'set' => Settings::of($business),
        ]);
    }

    public function edit(GarageJob $garageJob): View|RedirectResponse
    {
        if (! $garageJob->isOpen()) {
            return redirect()->route('panel.garage_jobs.show', $garageJob)->with('error', __('garage_jobs.errors.state', ['state' => __('garage_jobs.steps.'.$garageJob->step)]));
        }

        return view('garage_jobs::edit', ['job' => $garageJob->load('vehicle'), 'last' => Vehicles::lastReading($garageJob->vehicle, (string) $garageJob->getKey())]);
    }

    public function update(GarageJobRequest $request, GarageJob $garageJob): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageJob) {
            Jobs::change($garageJob, $request->validated(), (string) $request->user()->getKey());

            return $this->to($garageJob, 'changed');
        });
    }

    /** The customer agrees. */
    public function yes(GarageJobStepRequest $request, GarageJob $garageJob): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageJob) {
            Consents::give($garageJob, ['agreed_paisa' => $request->paisa('agreed'), 'words' => $request->validated('yes_words'), 'start' => $request->boolean('start')] + $request->safe()->only(['how', 'said_by', 'said_on']), (string) $request->user()->getKey());

            return $this->to($garageJob, 'agreed');
        });
    }

    /** The customer does not want the work. */
    public function no(GarageJobStepRequest $request, GarageJob $garageJob): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageJob) {
            Steps::refuse($garageJob, $request->validated('why'), $request->paisa('fee'), (string) $request->user()->getKey());

            return $this->to($garageJob, 'refused');
        });
    }

    /** The vehicle went home: there was nothing to bill, or the bill was made before. */
    public function deliver(GarageJobStepRequest $request, GarageJob $garageJob): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageJob) {
            Jobs::deliver($garageJob, $request->validated('given_on'), (string) $request->user()->getKey(), $request->validated('taken_by'));

            return $this->to($garageJob, 'delivered');
        });
    }

    public function undeliver(Request $request, GarageJob $garageJob): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageJob) {
            Jobs::undeliver($garageJob, (string) $request->user()->getKey());

            return $this->to($garageJob, 'undelivered');
        });
    }

    public function cancel(GarageJobStepRequest $request, GarageJob $garageJob): RedirectResponse
    {
        return $this->doing(function () use ($request, $garageJob) {
            Jobs::cancel($garageJob, $request->validated('reason'), (string) $request->user()->getKey());

            return $this->to($garageJob, 'cancelled');
        });
    }

    /** What the customer takes home when he leaves the vehicle; ?paper=a5|thermal80|thermal58 */
    public function slip(Request $request, GarageJob $garageJob): View
    {
        return view('garage_jobs::slip', $this->paper($request, $garageJob, 'slip'));
    }

    public function estimate(Request $request, GarageJob $garageJob): View
    {
        return view('garage_jobs::estimate', $this->paper($request, $garageJob, 'estimate'));
    }

    public function settings(): View
    {
        return view('garage_jobs::settings', ['set' => Settings::of(CurrentBusiness::get())]);
    }

    public function saveSettings(GarageJobSettingsRequest $request): RedirectResponse
    {
        Settings::save(CurrentBusiness::get(), $request->values());

        return redirect()->route('panel.garage_jobs.settings')->with('success', __('garage_jobs.done.settings'));
    }

    /** @return array<string, mixed> */
    private function paper(Request $request, GarageJob $job, string $what): array
    {
        $business = CurrentBusiness::get();
        $paper = in_array($request->query('paper'), ['thermal80', 'thermal58'], true) ? (string) $request->query('paper') : 'a5';
        $layout = PrintLayout::for($business, 'receipt', null, $paper);
        $lines = Lines::of($job);
        $free = Comebacks::freeIds($job);

        return ['layout' => $layout, 'paper' => $paper, 'title' => __('garage_jobs.'.$what.'.title', [], $layout['language']), 'docNumber' => (string) $job->serial, 'docDate' => PrintLayout::num($layout, $job->taken_at->setTimezone('Asia/Dhaka')->format('d-m-Y')), 'job' => $job->load(['vehicle', 'party', 'problems', 'operation']), 'lines' => $lines, 'free' => $free, 'sums' => Lines::pays($job, $business, $lines, $free), 'set' => Settings::of($business)];
    }

    private function to(GarageJob $job, string $done): RedirectResponse
    {
        return redirect()->route('panel.garage_jobs.show', $job)->with('success', __('garage_jobs.done.'.$done, ['n' => $job->number()]));
    }
}
