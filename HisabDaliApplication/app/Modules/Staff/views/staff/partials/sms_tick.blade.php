{{-- M02.02 "tell by SMS" of an invitation: the tick, what it costs and the text; without balance or a working SMS service why not. $quiet: say nothing then (a family without SMS). $sample: show the text too. $for: the membership, when there is one. Added by hand (batch 49). --}}
@php
    use App\Modules\Staff\Support\InviteSms;
    use App\Support\Display;
    $smsPlan = InviteSms::plan(\App\Support\Access\CurrentBusiness::get(), $for ?? null, ($lookup ?? null) !== \App\Support\Access\StaffAccounts::NONE);
    $smsReady = $smsPlan['state'] === 'ready';
@endphp
@if ($smsReady || ! ($quiet ?? false))
    <div class="mt-4 text-sm">
        <label @class(['flex items-start gap-2', 'text-gray-500' => ! $smsReady])>
            <input type="checkbox" name="send_sms" value="1" class="mt-0.5" @checked($smsReady && (session()->hasOldInput() ? old('send_sms') : true)) @disabled(! $smsReady)>
            <span>{{ __('staff.sms.tick') }}
                <span class="block text-xs">{{ __('staff.sms.'.($smsReady ? 'cost' : $smsPlan['state'].'_form'), ['n' => Display::number($smsPlan['segments']), 'left' => Display::number($smsPlan['balance'])]) }}@if ($hint ?? null) {{ $hint }}@endif</span></span>
        </label>
        @if ($smsPlan['state'] === InviteSms::EMPTY)
            @allowed('core.billing.sms.view')
            <a href="{{ route('panel.sms_purchases.index') }}" class="btn-link !px-0 text-xs">{{ __('staff.sms.buy') }}</a>
            @endallowed
        @endif
        @if ($smsReady && ($sample ?? false))
            <p class="mt-2 rounded-lg bg-gray-50 p-3 text-xs text-gray-600"><span class="font-medium">{{ __('staff.sms_preview') }}:</span> {{ $smsPlan['text'] }}</p>
        @endif
    </div>
@endif
