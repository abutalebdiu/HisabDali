<?php

namespace App\Modules\FlatNotices\Controllers;

use App\Modules\FlatNotices\Requests\SmsPickRequest;
use App\Modules\FlatNotices\Support\BuildingSms;
use App\Modules\Funds\Controllers\SaysNo;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** M50.05 The same two steps for a notice, a reminder and the account of a month: look at words and cost, then say yes. Added by hand (batch 31). */
trait SmsPages
{
    use SaysNo;

    /** @param Collection<array-key, object> $rows with party, sms_ok, body @param array<string, string> $keep fields that go with the yes */
    private function sending(SmsPickRequest $request, string $kind, string $ref, Collection $rows, string $action, string $back, string $after, array $keep = []): View|RedirectResponse
    {
        $business = self::business();
        $plan = BuildingSms::plan($business, $kind, $ref, $rows, $request->picked());

        if (! $request->boolean('yes')) {
            return view('flat_notices::look', ['plan' => $plan, 'action' => $action, 'back' => $back, 'keep' => $keep, 'open' => BuildingSms::open()]);
        }

        return $this->trying(function () use ($business, $kind, $ref, $plan, $request, $after) {
            $done = BuildingSms::send($business, $kind, $ref, $plan, (string) $request->user()->getKey());

            return redirect()->to($after)->with($done['sent'] > 0 ? 'success' : 'error', __('flat_notices.done.sms', ['sent' => Display::number($done['sent']), 'failed' => Display::number($done['failed'])]).($done['empty'] ? ' '.__('flat_notices.errors.sms_balance') : ''));
        });
    }
}
