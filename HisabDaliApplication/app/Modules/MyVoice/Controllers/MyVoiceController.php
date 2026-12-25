<?php

namespace App\Modules\MyVoice\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\AiDrafts\Support\EntryDrafts;
use App\Modules\MyTasks\Models\MyTask;
use App\Modules\MyTasks\Support\TaskException;
use App\Modules\MyTasks\Support\TaskInput;
use App\Modules\MyTasks\Support\TaskSettings;
use App\Modules\MyVoice\Requests\ConfirmRequest;
use App\Modules\MyVoice\Support\AiHelp;
use App\Modules\MyVoice\Support\Headings;
use App\Modules\MyVoice\Support\Mic;
use App\Modules\MyVoice\Support\Pending;
use App\Modules\MyVoice\Support\Reader;
use App\Modules\MyVoice\Support\VoiceSave;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * M56.05 Writing by speaking: the sentence, a page that shows what it was
 * understood as with every field open, and the press that saves it. Written
 * by hand (batch 34): it is a process and has no table. Our own rules read
 * the sentence (Reader); AI (M36.02) only on the person's press.
 */
class MyVoiceController extends Controller
{
    public function create(Request $request): View
    {
        return view('my_voice::create', ['mic' => Mic::since(self::business(), self::user($request)), 'text' => is_string(old('text')) ? old('text') : '', 'kinds' => VoiceSave::kinds()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $text = $request->input('text');
        $text = is_string($text) ? trim((string) BanglaInput::text($text)) : '';
        $max = (int) config('hisabdali.my_voice.max', 500);

        if (mb_strlen($text) > $max) {
            return redirect()->route('panel.my_voice.create')->withInput(['text' => mb_substr($text, 0, $max)])->withErrors(['text' => __('my_voice.errors.long', ['n' => Display::number($max)])]);
        }
        if (Reader::read($text, TaskSettings::now())['empty']) {
            return redirect()->route('panel.my_voice.create')->withErrors(['text' => __('my_voice.errors.empty')]);
        }

        Pending::put($request, $text);

        return redirect()->route('panel.my_voice.check');
    }

    public function check(Request $request): View|RedirectResponse
    {
        $pending = Pending::get($request);

        if ($pending === null) {
            return redirect()->route('panel.my_voice.create')->with('error', __('my_voice.errors.gone'));
        }

        $business = self::business();
        $kinds = VoiceSave::kinds();
        $headings = array_map(fn (string $k) => VoiceSave::headings($business, $k), [Reader::EXPENSE => Reader::EXPENSE, Reader::INCOME => Reader::INCOME]);
        $as = (array) $request->query('as', []);
        $items = [];
        $ask = false;

        foreach (Reader::read($pending['text'], TaskSettings::now())['items'] as $n => $item) {
            $ask = $ask || ($item['kind'] !== Reader::TASK && ! $item['sure']);
            $chosen = in_array($as[$n] ?? null, ['skip', ...$kinds], true) ? $as[$n] : null;
            $kind = $chosen ?? (in_array($item['kind'], $kinds, true) ? $item['kind'] : ($kinds[0] ?? 'skip'));
            $code = $kind === $item['kind'] ? $item['heading'] : null;
            // A note about the first guess says nothing once another kind is chosen.
            $notes = $kind === $item['kind'] ? $item['notes'] : [];
            $heading = $kind === Reader::TASK || $kind === 'skip' ? null : Headings::account($business, $code, $item['title'], $headings[$kind]);
            $heading === null || $notes = array_values(array_filter($notes, fn (array $note) => $note[0] !== 'heading'));
            $items[$n] = [
                'kind' => $kind, 'said' => $item['kind'], 'unsure' => ! $item['sure'] && $chosen === null, 'title' => $item['title'], 'notes' => $notes,
                'task' => $kind === Reader::TASK ? TaskInput::from($item['kind'] === Reader::TASK ? $item : ['title' => $item['title']]) : null,
                'amount' => $item['paisa'] === null ? null : rtrim(rtrim(number_format($item['paisa'] / 100, 2, '.', ''), '0'), '.'),
                'on' => $item['kind'] === Reader::TASK ? TaskSettings::today() : $item['day'], 'heading' => $heading, 'note' => $item['title'],
            ];
        }

        return view('my_voice::check', ['text' => $pending['text'], 'key' => $pending['key'], 'items' => $items, 'kinds' => $kinds, 'headings' => $headings, 'places' => VoiceSave::places($business), 'ai' => $ask && AiHelp::offered($business, self::user($request))]);
    }

    public function confirm(ConfirmRequest $request): RedirectResponse
    {
        $items = $request->items();

        try {
            $made = VoiceSave::all(self::business(), $items, strtolower((string) $request->validated('form_key')), (string) self::user($request)->getKey());
        } catch (TaskException $e) {
            return $this->refused($items, $e->getMessage());
        } catch (Throwable $e) {
            return $this->refused($items, Vouchers::message($e) ?? throw $e);
        }

        Pending::forget($request);
        $tasks = count(array_filter($made, fn (mixed $m) => $m instanceof MyTask));
        $money = count(array_filter($made, fn (mixed $m) => $m instanceof Voucher));
        $said = array_filter([$tasks > 0 ? __('my_voice.said.tasks', ['n' => Display::number($tasks)]) : null, $money > 0 ? __('my_voice.said.money', ['n' => Display::number($money)]) : null]);

        return redirect()->route('panel.my_voice.create')->with('success', $made === [] ? __('my_voice.said.none') : implode(' ', $said));
    }

    /** "বাদ দিন": the sentence is forgotten. */
    public function discard(Request $request): RedirectResponse
    {
        Pending::forget($request);

        return redirect()->route('panel.my_voice.create')->with('success', __('my_voice.said.none'));
    }

    public function mic(Request $request): RedirectResponse
    {
        Mic::set(self::business(), self::user($request), $on = $request->boolean('on'));

        return redirect()->route('panel.my_voice.create')->with('success', __('my_voice.said.'.($on ? 'mic_on' : 'mic_off')));
    }

    /** The person's own press: the sentence goes to the AI of M36.02, whose page takes over. */
    public function ai(Request $request): RedirectResponse
    {
        $pending = Pending::get($request);

        if ($pending === null || ! AiHelp::offered(self::business(), self::user($request))) {
            return redirect()->route($pending === null ? 'panel.my_voice.create' : 'panel.my_voice.check')->with('error', __('my_voice.errors.'.($pending === null ? 'gone' : 'ai')));
        }

        $result = EntryDrafts::start(self::business(), self::user($request), Str::squish($pending['text']), null, $pending['key']);

        if ($result['draft'] === null) {
            return redirect()->route('panel.my_voice.check')->with('error', $result['message']);
        }

        Pending::forget($request);

        return redirect()->route('panel.ai_drafts.show', $result['draft']);
    }

    // ------------------------------------------------------------------ inside

    /** @param list<array<string, mixed>> $items */
    private function refused(array $items, string $words): RedirectResponse
    {
        return redirect()->route('panel.my_voice.check', ['as' => array_map(fn (array $i) => $i['kind'], $items)])->withInput()->withErrors(['form' => $words]);
    }

    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
