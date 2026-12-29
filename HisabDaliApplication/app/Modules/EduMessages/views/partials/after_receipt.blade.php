{{-- M73.03 On the page of a receipt: the SMS to the guardian went, waits, or can be sent now. Needs $receipt (EduReceipt), $house. Not for paper. Added by hand (batch 43). --}}
@php
    use App\Modules\EduMessages\Models\EduMessage; use App\Modules\EduMessages\Support\GuardianSms; use App\Modules\EduMessages\Support\ReceiptSms; use App\Modules\EduStudents\Support\Houses; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('edu_messages.receipt.'.$k, $v);
    $sms = ReceiptSms::state(CurrentBusiness::get(), $house, $receipt);
    $maySend = Access::allows(Houses::key($house, 'message.send'));
    $told = $sms['sent']?->state;
@endphp
@if ($told !== null || $maySend || ! in_array($sms['block'], ['off', 'undone'], true))
<section class="card mt-4 max-w-xl text-sm print:hidden"><h2 class="font-semibold">{{ $w('title') }}</h2>
    @if ($told === EduMessage::SENT)<p class="mt-1">{{ $w('sent', ['date' => Display::date($sms['sent']->day)]) }}</p>
    @elseif ($told === EduMessage::SENDING)<p class="mt-1">{{ $w('sending') }}</p>
    @elseif ($told === EduMessage::FAILED)<p class="mt-1 text-amber-800">{{ $w('failed') }}</p>@endif
    @if ($sms['block'] === null)
        @if ($maySend)
            <p class="mt-1 whitespace-pre-line rounded-lg bg-gray-50 px-3 py-2">{{ $sms['plan']['ready'][0]->body }}</p>
            <p class="mt-1 text-gray-600">{{ $w('cost', ['segments' => Display::number($sms['plan']['preview']['segments']), 'balance' => Display::number($sms['plan']['preview']['balance'])]) }}</p>
            @if ($sms['plan']['preview']['enough'])<form method="POST" action="{{ Houses::route($house, 'messages.receipt', $receipt) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary w-full sm:w-auto">{{ $w('send') }}</button></form>
            @else<p class="mt-1 text-amber-800">{{ __('edu_messages.errors.balance') }}</p>@endif
        @endif
    @elseif ($sms['block'] === 'hours')<p class="mt-1 text-gray-600">{{ ReceiptSms::waits(CurrentBusiness::get(), $house, $receipt) ? $w('later') : __('edu_messages.closed', GuardianSms::hourWords()) }}</p>
    @elseif ($sms['block'] === 'off')<p class="mt-1 text-gray-600">{{ $w('off') }} @if ($maySend)<a href="{{ Houses::route($house, 'messages.index') }}#settings" class="underline">{{ $w('open') }}</a>@endif</p>
    @elseif (in_array($sms['block'], ['not_agreed', 'no_mobile'], true) || ($sms['block'] === 'told' && $told === EduMessage::FAILED))<p class="mt-1 text-gray-600">{{ $w($sms['block']) }}</p>@endif
</section>
@endif
