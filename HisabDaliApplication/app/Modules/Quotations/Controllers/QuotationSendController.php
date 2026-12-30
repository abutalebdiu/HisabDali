<?php

namespace App\Modules\Quotations\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Support\QuotationException;
use App\Modules\Quotations\Support\QuotationPaper;
use App\Modules\Quotations\Support\Quotations;
use App\Modules\Quotations\Support\QuotationSettings;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * M12.07 Sending a quotation: the print page (M12.08 layout, doc type
 * "quotation"; "PDF" is the browser's "Save as PDF", there is no PDF
 * library), a signed share link that opens it without signing in until it
 * expires (like the sales memo, M12.04), and an SMS through the
 * business's own SMS balance (BusinessSms): the text and its cost are
 * shown first and it goes only when the user presses Send. Sharing or
 * texting a draft, or "mark as sent" after printing, makes it "sent". Written by hand.
 */
class QuotationSendController extends Controller
{
    /** The print page inside the panel. */
    public function print(Request $request, Quotation $quotation): View
    {
        return $this->render($quotation, $request->query('paper'), shared: false);
    }

    /** "I gave it to the customer" (printed or by hand): a draft becomes sent. */
    public function markSent(Quotation $quotation): RedirectResponse
    {
        try {
            Quotations::markSent($quotation, 'print', (string) Auth::id());
        } catch (QuotationException $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('panel.quotations.show', $quotation)->with('success', __('quotations.flash.sent', ['number' => $quotation->displayNumber()]));
    }

    /** Make a share link; it opens the print page without signing in until it expires. */
    public function link(Quotation $quotation): RedirectResponse
    {
        try {
            Quotations::markSent($quotation, 'link', (string) Auth::id());
        } catch (QuotationException $e) {
            return back()->with('error', $e->userMessage());
        }

        $days = (int) QuotationSettings::get('link_days');

        return back()->with('quotation_link', QuotationPaper::link($quotation))->with('success', __('quotations.send.link_made', ['days' => $days]));
    }

    /** The shared page, outside the panel: the signature (and its expiry) is the only key. */
    public function shared(Request $request, string $quotation): View
    {
        $found = Quotation::withoutGlobalScope('business')->whereKey($quotation)->first();
        abort_unless($found && $found->status !== Quotation::CANCELLED, 404);

        return $this->render($found, null, shared: true);
    }

    /** The SMS preview: text (editable), mobile, segments and the business's SMS balance. */
    public function sms(Request $request, Quotation $quotation): View|RedirectResponse
    {
        if (! $quotation->isSendable()) {
            return redirect()->route('panel.quotations.show', $quotation)->with('error', __('quotations.errors.not_sendable'));
        }

        $business = CurrentBusiness::get();
        $mobile = (string) old('mobile', (string) $quotation->customerMobile());
        $withLink = $request->boolean('link', true);
        $text = (string) old('text', QuotationPaper::smsText($business, $quotation, $withLink ? QuotationPaper::link($quotation) : null));
        $preview = BusinessSms::preview($business, [[$mobile, $text]]);

        return view('quotations::quotations.sms', [
            'quotation' => $quotation,
            'mobile' => $mobile,
            'text' => $text,
            'withLink' => $withLink,
            'preview' => $preview,
            'max' => (int) QuotationSettings::get('sms_max_chars'),
        ]);
    }

    /** Send the SMS the user saw; it is charged to the business's SMS balance. */
    public function sendSms(Request $request, Quotation $quotation): RedirectResponse
    {
        $request->merge(['mobile' => BanglaInput::mobile((string) $request->input('mobile', ''))]);
        $data = Validator::make($request->all(), [
            'mobile' => ['required', ...FieldRules::mobile()],
            'text' => ['required', 'string', 'min:2', 'max:'.(int) QuotationSettings::get('sms_max_chars')],
        ], [], ['mobile' => __('quotations.send.mobile'), 'text' => __('quotations.send.text')])->validate();

        if (! $quotation->isSendable()) {
            return back()->with('error', __('quotations.errors.not_sendable'));
        }

        /** @var Business $business */
        $business = CurrentBusiness::get();
        $quotation->loadMissing('party');
        $sms = BusinessSms::send($business, (string) $data['mobile'], (string) $data['text'], (string) QuotationSettings::get('sms_purpose'), $quotation->party, $quotation, (string) Auth::id());

        if (in_array($sms->status, [SmsMessage::SENT, SmsMessage::DELIVERED, SmsMessage::QUEUED], true)) {
            Quotations::markSent($quotation, 'sms', (string) Auth::id(), (string) $data['mobile']);

            return redirect()->route('panel.quotations.show', $quotation)->with('success', __('quotations.send.sms_sent', ['count' => $sms->segments]));
        }

        Audit::record('core.sales.quotation.sms_failed', $quotation,
            summary: __('quotations.audit.sms_failed', ['number' => $quotation->displayNumber(), 'error' => \App\Modules\Sms\Support\SmsGateways::why($sms->error, 'bn')], 'bn'),
            meta: ['sms_id' => (string) $sms->getKey(), 'status' => $sms->status, 'error' => $sms->error]);

        return back()->withInput()->with('error', __('quotations.send.sms_failed.'.($sms->status === SmsMessage::NO_BALANCE ? 'no_balance' : (in_array($sms->error, ['invalid_mobile', 'opt_out', 'too_long', 'body_length'], true) ? $sms->error : 'other'))));
    }

    private function render(Quotation $quotation, mixed $paper, bool $shared): View
    {
        $data = QuotationPaper::data($quotation, in_array($paper, ['a4', 'a5', 'thermal80'], true) ? $paper : null);
        App::setLocale($data['lang']);

        return view('quotations::print.quotation', $data + ['shared' => $shared]);
    }
}
