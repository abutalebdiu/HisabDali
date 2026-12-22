<?php

namespace App\Modules\OrderMessages\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Support\NotifySettings;
use App\Modules\OrderMessages\Models\OrderSms;
use App\Modules\OrderMessages\Requests\OrderMessageSwitchesRequest;
use App\Modules\OrderMessages\Requests\OrderMessageWordsRequest;
use App\Modules\OrderMessages\Support\OrderEvents;
use App\Modules\OrderMessages\Support\OrderMessageSettings;
use App\Modules\OrderMessages\Support\OrderSmsSender;
use App\Modules\OrderMessages\Support\OrderTexts;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** M22.04 What is told about an order, how and in which words (/admin/order_messages). Added by hand (batch 15). */
class OrderMessageController extends Controller
{
    public function index(): View
    {
        $quiet = (array) NotifySettings::get('quiet_hours');

        return view('order_messages::admin.index', [
            'settings' => OrderMessageSettings::all(),
            'month' => OrderSmsSender::month(),
            'quiet' => ['from' => Display::digits((string) ($quiet['start'] ?? '')), 'to' => Display::digits((string) ($quiet['end'] ?? ''))],
            'last' => OrderSms::query()->with(['order', 'business'])->orderByDesc('created_at')->orderByDesc('id')->paginate((int) OrderMessageSettings::get('per_page')),
        ]);
    }

    public function update(OrderMessageSwitchesRequest $request): RedirectResponse
    {
        OrderMessageSettings::saveSwitches($request->switches(), $request->limits(), (string) $request->validated('change_reason'));

        return redirect()->route('admin.order_messages.index')->with('success', __('order_messages.saved'));
    }

    public function edit(string $side, string $notice): View
    {
        $event = OrderEvents::eventOf($side, $notice) ?? abort(404);
        $words = [];
        $shown = [];

        foreach (OrderEvents::parts($side, $event) as $part) {
            foreach (['bn', 'en'] as $locale) {
                $words[$part][$locale] = OrderTexts::now($side, $notice, $part, $locale);
                $shown[$part][$locale] = OrderTexts::make($side, $notice, $part, $locale, OrderTexts::example($locale));
            }
        }

        return view('order_messages::admin.edit', [
            'side' => $side, 'notice' => $notice, 'event' => $event, 'words' => $words, 'shown' => $shown, 'places' => OrderTexts::places($side, $notice),
            'own' => isset(OrderMessageSettings::all()['texts'][$side.'.'.str_replace('.', '-', $notice)]),
        ]);
    }

    public function words(OrderMessageWordsRequest $request, string $side, string $notice): RedirectResponse
    {
        OrderMessageSettings::saveWords($side, $notice, $request->words());

        return redirect()->route('admin.order_messages.edit', [$side, $notice])->with('success', __('order_messages.saved'));
    }

    public function reset(string $side, string $notice): RedirectResponse
    {
        abort_if(OrderEvents::eventOf($side, $notice) === null, 404);
        OrderMessageSettings::saveWords($side, $notice, null);

        return redirect()->route('admin.order_messages.edit', [$side, $notice])->with('success', __('order_messages.reset_done'));
    }
}
