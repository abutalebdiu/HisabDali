<?php

namespace App\Modules\BookWarnings\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BookWarnings\Models\BookWarning;
use App\Modules\BookWarnings\Requests\SettleRequest;
use App\Modules\BookWarnings\Support\Looks;
use App\Modules\BookWarnings\Support\WarningAccess;
use App\Modules\BookWarnings\Support\WarningException;
use App\Modules\BookWarnings\Support\Warnings;
use App\Modules\BookWarnings\Support\WarningSettings;
use App\Modules\BookWarnings\Support\WarningText;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M36.06 The list of what to look at again, the button that looks now, and the two answers. Added by hand (batch 24). */
class BookWarningController extends Controller
{
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $id = (string) $business->getKey();
        $kinds = WarningAccess::mine($business);
        $topics = array_values(array_unique(array_map(fn (string $k) => BookWarning::topicOf($k), $kinds)));
        $topic = in_array($request->query('topic'), $topics, true) ? (string) $request->query('topic') : null;
        $done = $request->query('show') === 'done';

        $warnings = BookWarning::query()->whereIn('kind', $kinds)->when($topic, fn ($q) => $q->where('topic', $topic));
        $warnings = $done ? $warnings->done()->orderByRaw('GREATEST(gone_at, settled_at) DESC NULLS LAST') : $warnings->open()->orderByDesc('found_at');
        $warnings = $warnings->orderByDesc('amount_paisa')->orderBy('id')->paginate((int) WarningSettings::get('per_page'))->withQueryString();
        WarningText::load($warnings->getCollection());

        // The page still says "new" this once.
        $done || Warnings::seen($id, $warnings->getCollection()->where('state', BookWarning::FRESH)->modelKeys());

        return view('book_warnings::book_warnings.index', [
            'business' => $business, 'warnings' => $warnings, 'topics' => $topics, 'topic' => $topic, 'done' => $done, 'last' => Looks::lastLook($id),
            'off' => array_values(array_diff(WarningSettings::possible($business), WarningSettings::topics($business))),
        ]);
    }

    public function look(): RedirectResponse
    {
        try {
            $new = Looks::now(CurrentBusiness::get());
        } catch (WarningException $e) {
            return redirect()->route('panel.book_warnings.index')->with('error', $e->getMessage());
        }

        return redirect()->route('panel.book_warnings.index')->with('success', $new > 0 ? __('book_warnings.done.looked', ['count' => Display::number($new)]) : __('book_warnings.done.nothing'));
    }

    public function settle(SettleRequest $request, BookWarning $warning): RedirectResponse
    {
        return $this->answer($warning, function () use ($request, $warning) {
            $row = Warnings::settle($warning, $request->validated('state'), $request->validated('note'), $request->boolean('mute'), (string) $request->user()->getKey());

            return __('book_warnings.done.'.($row->state === BookWarning::OK ? ($request->boolean('mute') ? 'muted' : 'ok') : 'wrong'));
        });
    }

    public function again(BookWarning $warning): RedirectResponse
    {
        return $this->answer($warning, function () use ($warning) {
            Warnings::reopen($warning);

            return __('book_warnings.done.again');
        });
    }

    /** @param callable(): string $do the words when it went well */
    private function answer(BookWarning $warning, callable $do): RedirectResponse
    {
        // Of a page the person may not open: as if it were not there.
        abort_unless(in_array($warning->kind, WarningAccess::mine(CurrentBusiness::get()), true), 404);

        try {
            return redirect()->back(fallback: route('panel.book_warnings.index'))->with('success', $do());
        } catch (WarningException $e) {
            return redirect()->back(fallback: route('panel.book_warnings.index'))->with('error', $e->getMessage());
        }
    }
}
