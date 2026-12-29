<?php

namespace App\Modules\EduMessages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\EduBatches\Models\EduBatch;
use App\Modules\EduMessages\Models\EduMessage;
use App\Modules\EduMessages\Requests\EduMessageSettingRequest;
use App\Modules\EduMessages\Requests\EduPickRequest;
use App\Modules\EduMessages\Support\DuesSms;
use App\Modules\EduMessages\Support\EduMessageException;
use App\Modules\EduMessages\Support\GuardianSms;
use App\Modules\EduMessages\Support\MessageSettings;
use App\Modules\EduMessages\Support\ReceiptSms;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduTutor\Support\Tuitions;
use App\Modules\Sms\Support\SmsWallet;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M73.03 SMS to guardians (/panel/school_messages, /panel/coaching_messages):
 * who owes and can get one, who has not said yes yet, the switches. What is
 * owed and who the students are is shown only to who may see fees and
 * students. Written by hand (batch 43): a process, no list of rows.
 */
class EduMessageController extends Controller
{
    use HousePages;

    public function index(Request $request): View
    {
        [$business, $house] = [self::business(), self::house()];
        $settings = MessageSettings::of($business, $house);
        $sees = self::may('fee.view') && self::may('student.view');
        $group = self::asked($request, 'group');
        $rows = $sees ? DuesSms::rows($business, $house, $group) : collect();
        $shown = $rows->take((int) MessageSettings::get('list_max'));

        return view('edu_messages::index', [
            'house' => $house, 'settings' => $settings, 'sees' => $sees, 'group' => $group, 'groups' => $sees ? Groups::options($business, $house) : [],
            'rows' => $shown, 'count' => $rows->count(), 'blocks' => GuardianSms::plan($business, $house, EduMessage::DUES, '', $shown)['blocks'],
            'without' => self::may('student.view') ? DuesSms::without($business, $house, $group) : null,
            'places' => $house === Houses::TUTOR ? Tuitions::query($business)->whereIn('state', [EduBatch::RUNNING, EduBatch::PLANNED])->orderBy('starts_on')->orderBy('id')->get() : collect(),
            'open' => GuardianSms::open(), 'balance' => SmsWallet::balance($business), 'example' => DuesSms::example($business, $house),
            'went' => EduMessage::query()->where('house', $house)->where('state', EduMessage::SENT)->toBase()->groupBy('day', 'kind')->orderByDesc('day')->orderBy('kind')->limit(6)->selectRaw('day, kind, count(*) as n')->get(),
        ]);
    }

    /** First what it takes, then the yes. */
    public function send(EduPickRequest $request): View|RedirectResponse
    {
        [$business, $house] = [self::business(), self::house()];
        abort_unless(self::may('fee.view') && self::may('student.view'), 403);

        return $this->looking(function () use ($request, $business, $house) {
            MessageSettings::of($business, $house)['dues'] || throw new EduMessageException('off');
            $plan = GuardianSms::plan($business, $house, EduMessage::DUES, '', DuesSms::rows($business, $house), $request->picked());

            if (! $request->boolean('yes')) {
                return view('edu_messages::look', ['house' => $house, 'plan' => $plan, 'open' => GuardianSms::open(), 'action' => Houses::route($house, 'messages.send'), 'back' => Houses::route($house, 'messages.index')]);
            }

            return self::told(GuardianSms::send($business, $house, EduMessage::DUES, '', $plan, (string) $request->user()->getKey()), Houses::route($house, 'messages.index'));
        });
    }

    /** One receipt, from its own page: the words and the cost stand beside the button. */
    public function receipt(Request $request, string $receipt): RedirectResponse
    {
        [$business, $house] = [self::business(), self::house()];
        abort_unless(self::may('fee.view'), 403);
        $row = ReceiptSms::find($business, $house, $receipt);
        abort_if($row === null, 404);

        return $this->trying(fn () => self::told(ReceiptSms::send($business, $house, $row, (string) $request->user()->getKey()), Houses::route($house, 'fees.receipt', $row)));
    }

    public function settings(EduMessageSettingRequest $request): RedirectResponse
    {
        MessageSettings::save(self::business(), self::house(), $request->settings());

        // M75.04 One form for the switch of all and those of each place.
        if (self::house() === Houses::TUTOR) {
            $on = array_map(strtolower(...), (array) ($request->validated('places') ?? []));
            Tuitions::query(self::business())->whereIn('state', [EduBatch::RUNNING, EduBatch::PLANNED])->get()->each(fn (EduBatch $p) => Tuitions::remind($p, in_array((string) $p->getKey(), $on, true)));
        }

        return redirect()->to(Houses::route(self::house(), 'messages.index'))->with('success', __('edu_messages.done.settings'));
    }

    /** @param \Closure(): (View|RedirectResponse) $do */
    private function looking(\Closure $do): View|RedirectResponse
    {
        try {
            return $do();
        } catch (EduMessageException $e) {
            return redirect()->to(Houses::route(self::house(), 'messages.index'))->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        }
    }

    /** @param array{sent: int, failed: int, empty: bool} $done */
    private static function told(array $done, string $to): RedirectResponse
    {
        $words = __('edu_messages.done.sent', ['sent' => Display::number($done['sent'])]).($done['failed'] > 0 ? ' '.__('edu_messages.done.failed', ['failed' => Display::number($done['failed'])]) : '').($done['empty'] ? ' '.__('edu_messages.errors.balance') : '');

        return redirect()->to($to)->with($done['sent'] > 0 ? 'success' : 'error', $words);
    }
}
