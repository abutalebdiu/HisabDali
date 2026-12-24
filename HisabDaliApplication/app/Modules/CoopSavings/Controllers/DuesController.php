<?php

namespace App\Modules\CoopSavings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\CoopSavings\Requests\SavingRequest;
use App\Modules\CoopSavings\Support\DuesSms;
use App\Modules\CoopSavings\Support\SheetList;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M49.02 Whose savings have not all come, by how much and since when; kind words to copy, an SMS on wish. Added by hand (batch 30). */
class DuesController extends Controller
{
    use SavingPages;

    public function index(Request $request): View
    {
        $business = self::business();
        [$group, $words] = $this->filter($request);
        $rows = SheetList::dues($business, CoopSettings::today(), $group, $words);
        $told = DuesSms::told($business);
        $on = DuesSms::on($business);

        return view('coop_savings::dues', $this->page('dues') + ['rows' => $rows, 'group' => $group, 'words' => $words, 'sms' => $on, 'blocks' => $on ? $rows->mapWithKeys(fn (object $r) => [$r->id => DuesSms::block($r, $told)])->all() : [], 'texts' => $rows->mapWithKeys(fn (object $r) => [$r->id => DuesSms::text($business, $r->name, $r->owed, CoopSettings::today())])->all()]);
    }

    /** First what it takes, then, with a yes, sent. */
    public function sms(SavingRequest $request): View|RedirectResponse
    {
        $business = self::business();
        $rows = DuesSms::pick($business, SheetList::dues($business, CoopSettings::today()), array_map(strtolower(...), $request->validated('pick')));

        if (! $request->boolean('yes') && $rows->isNotEmpty() && DuesSms::on($business)) {
            return view('coop_savings::sms', $this->page('dues') + ['rows' => $rows, 'cost' => DuesSms::cost($business, $rows), 'text' => DuesSms::sms($business, $rows->first()->owed)]);
        }

        return $this->doing(function () use ($business, $rows, $request) {
            $done = DuesSms::send($business, $rows, (string) $request->user()->getKey());

            return redirect()->route('panel.coop_savings.dues')->with('success', __('coop_savings.done.sms', ['n' => Display::number($done['sent'])]).($done['failed'] > 0 ? ' '.__('coop_savings.done.sms_failed', ['n' => Display::number($done['failed'])]) : ''));
        }, route('panel.coop_savings.dues'));
    }
}
