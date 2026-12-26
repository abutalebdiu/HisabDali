<?php

namespace App\Modules\DairyBreeding\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\DairyBreeding\Models\DairyBreeding;
use App\Modules\DairyBreeding\Requests\BreedingRequest;
use App\Modules\DairyBreeding\Support\Breeding;
use App\Modules\DairyBreeding\Support\BreedingException;
use App\Modules\DairyBreeding\Support\BreedingList;
use App\Modules\DairyBreeding\Support\BreedingSettings;
use App\Modules\DairyCows\Support\Cows;
use App\Modules\DairyCows\Support\DairyException;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Requests\ReasonRequest;
use App\Modules\Livestock\Requests\RecordRequest;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M58.03 The cows by what comes next, one cow with all her rounds, and one small form for each step. Added by hand (batch 35). */
class DairyBreedingController extends Controller
{
    /** Right to take money back, as on the page of a record. */
    private const REVERSE_KEY = 'core.ledger.expense.reverse';

    public function index(): View
    {
        return view('dairy_breeding::dairy_breeding.index', ['lists' => BreedingList::of(CurrentBusiness::get()), 'mayWrite' => Access::allows('agri.livestock.record.create')]);
    }

    public function show(string $cow): View
    {
        $unit = Cows::find(CurrentBusiness::get(), $cow);
        $rounds = Breeding::rounds($unit);
        $last = $rounds->first();
        $here = $unit->asset->status === \App\Models\Asset::ACTIVE && Breeding::fits($unit);

        return view('dairy_breeding::dairy_breeding.show', [
            'cow' => $unit, 'state' => Breeding::state($unit), 'rounds' => $rounds, 'last' => $last, 'numbers' => BreedingList::numbers($unit, $rounds), 'days' => $last === null || ! $here ? [] : Breeding::days($last, $unit), 'fits' => Breeding::fits($unit), 'knows' => BreedingSettings::knows($unit),
            'steps' => $here && Access::allows('agri.livestock.record.create') ? self::steps($last, $unit) : [], 'calves' => LivestockUnit::query()->whereIn('id', $rounds->pluck('calves')->flatten()->all())->with('asset')->get()->keyBy('id'),
            'undoes' => $last?->lastStep() !== null && $this->mayUndo($last) ? $last->lastStep() : null, 'seesMoney' => Access::allows('agri.livestock.profit.view'),
        ]);
    }

    public function create(string $cow, string $step): View|RedirectResponse
    {
        $unit = Cows::find(CurrentBusiness::get(), $cow);
        $last = Breeding::latest($unit);

        // A link that is older than the last step: back to how she stands now.
        if (! in_array($step, self::steps($last, $unit), true)) {
            return redirect()->route('panel.dairy_breeding.show', $unit)->with('error', __('dairy_breeding.errors.not_now'));
        }

        $pays = $step === 'serve' && in_array('bought', RecordRequest::sources(), true) ? MoneyAccounts::options() : [];

        return view('dairy_breeding::dairy_breeding.step', [
            'cow' => $unit, 'step' => $step, 'last' => $last, 'knows' => BreedingSettings::knows($unit), 'today' => BreedingSettings::today(), 'formKey' => (string) Str::uuid(), 'payments' => $pays,
            'payment' => $pays === [] ? null : (Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($pays)), 'parties' => $pays === [] ? [] : Party::query()->pickable()->orderBy('name')->limit(300)->pluck('name', 'id')->all(),
            'due' => $step === 'check' && $last !== null && BreedingSettings::knows($unit) ? BreedingSettings::after($last->served_on->toDateString(), (int) BreedingSettings::get('due_days')) : null,
            'semen' => $step === 'serve' ? DairyBreeding::query()->whereNotNull('semen')->select('semen')->groupBy('semen')->orderByRaw('max(created_at) desc')->limit(8)->pluck('semen')->all() : [],
        ]);
    }

    public function store(BreedingRequest $request, string $cow, string $step): RedirectResponse
    {
        $unit = Cows::find(CurrentBusiness::get(), $cow);
        $data = $request->details();
        $by = (string) $request->user()->getKey();

        return $this->doing(function () use ($unit, $step, $data, $by) {
            match ($step) {
                'heat' => Breeding::heat($unit, $data, $by),
                'serve' => Breeding::serve($unit, $data, $by),
                'known' => Breeding::known($unit, $data, $by),
                'check' => Breeding::check($unit, $data, $by),
                'days' => Breeding::setDays($unit, $data, $by),
                'dry' => Breeding::dryOff($unit, $data, $by),
                'lost' => Breeding::lost($unit, $data, $by),
                'calve' => Breeding::calve($unit, $data, $by),
            };

            return redirect()->route('panel.dairy_breeding.show', $unit)->with('success', __('dairy_breeding.done.'.$step));
        });
    }

    public function undo(ReasonRequest $request, string $cow): RedirectResponse
    {
        $unit = Cows::find(CurrentBusiness::get(), $cow);
        $last = Breeding::latest($unit);
        abort_if($last === null, 404);
        abort_unless($this->mayUndo($last), 403);

        if ($last->lastStep() === 'serve' && $last->record?->voucher_id !== null && ($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        return $this->doing(function () use ($request, $unit) {
            Breeding::undo($unit, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.dairy_breeding.show', $unit)->with('success', __('dairy_breeding.done.undone'));
        });
    }

    /** What can be written now, the likeliest first. @return list<string> */
    public static function steps(?DairyBreeding $last, LivestockUnit $cow): array
    {
        return match (true) {
            $last?->isPregnant() => array_values(array_filter(['calve', $last->dried_on === null && Cows::group($cow) === 'milking' ? 'dry' : null, 'days', 'lost'])),
            $last?->waits() => ['check', 'heat', 'serve', 'calve', 'lost'],
            default => ['serve', 'heat', 'known', 'calve'],
        };
    }

    private function mayUndo(DairyBreeding $last): bool
    {
        $serves = $last->lastStep() === 'serve' && $last->record?->voucher_id !== null;

        return Access::allows('agri.livestock.record.cancel') && (! $serves || Access::allows(self::REVERSE_KEY));
    }

    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (BreedingException|LivestockException|DairyException $e) {
            // The day of a record is "on" here.
            $field = ['done_on' => 'on', 'in_milk_since' => 'on', 'dry_since' => 'on'][$e->field] ?? $e->field;

            return back()->withInput()->withErrors([$field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return back()->withInput()->with('error', $message);
        }
    }
}
