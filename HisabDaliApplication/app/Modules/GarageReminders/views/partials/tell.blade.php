{{-- M84.05 Telling the customer of a next service: the call, the text to copy, the SMS, "told". Needs $row, $item (SmsItem), $text. Only for those who do the work of the day: the number of the customer is in it. Added by hand (batch 47). --}}
@php use App\Modules\Sms\Support\SmsText; use App\Support\Access\Access; use App\Support\Display; @endphp
<div class="mt-2">
    @if ($item->mobile() !== null)<a href="tel:{{ $item->mobile() }}" class="btn-secondary">@include('site.partials.icon', ['name' => 'call', 'class' => 'h-4 w-4']) {{ __('garage_reminders.list.call') }}</a>@endif
    <details class="mt-2"><summary class="cursor-pointer py-1 text-gray-700">{{ $item->told !== null ? __('garage_reminders.told.'.$item->told->state) : __('garage_reminders.list.tell') }}</summary>
        <p class="mt-1 select-all rounded-lg bg-gray-50 px-3 py-2 text-gray-800">{{ $text }}</p><p class="mt-1 text-xs text-gray-600">{{ __('garage_sms.list.copy') }}</p>
        @if (! $item->isTold())
            @if ($item->noSms !== null)<p class="mt-1 text-xs text-gray-600">{{ __('garage_sms.why.'.$item->noSms) }}</p>@endif
            <div class="mt-2 flex flex-wrap items-center gap-2">
                @if ($item->noSms === null && Access::allows('service.garage.reminder.manage'))<form method="POST" action="{{ route('panel.garage_reminders.sms', $row) }}">@csrf<button type="submit" class="btn-secondary">{{ __('garage_sms.list.send', ['n' => Display::number(SmsText::segments($text))]) }}</button></form>
                @elseif ($item->noSms === 'not_agreed')<form method="POST" action="{{ route('panel.garage_sms.consent', $item->party) }}">@csrf<button type="submit" name="yes" value="1" class="btn-secondary">{{ __('garage_sms.list.agree') }}</button></form>@endif
                <form method="POST" action="{{ route('panel.garage_reminders.told', $row) }}">@csrf<button type="submit" class="btn-link">{{ __('garage_sms.list.told') }}</button></form>
            </div>
        @elseif ($item->told->state === 'told')
            <form method="POST" action="{{ route('panel.garage_reminders.untold', $row) }}" class="mt-2">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0">{{ __('garage_sms.list.untold') }}</button></form>
        @endif
        @if ($item->agreed === true)<form method="POST" action="{{ route('panel.garage_sms.consent', $item->party) }}" class="mt-1">@csrf<button type="submit" name="yes" value="0" class="btn-link !px-0 text-gray-600">{{ __('garage_sms.list.no_more') }}</button></form>@endif
    </details>
</div>
