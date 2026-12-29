{{-- M78.03 One owner and one day in the list: his animals, "given", the call and the SMS. Needs $rows (VetVaccine of one owner and day), $sms (OwnerDay or null), $text (closure), $today. Added by hand (batch 45). --}}
@php
    use App\Support\Access\Access; use App\Support\Display;
    $party = $rows->first()->animal->party; $day = $rows->first()->due_on; $may = Access::allows('health.vet.vaccine.record');
@endphp
<li class="card !p-4">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <p class="min-w-0"><span class="font-semibold">{{ $party->name }}</span>@if ($party->village)<span class="block text-sm text-gray-600">{{ $party->village }}</span>@endif</p>
        <span @class(['shrink-0 rounded-full px-2 py-0.5 text-xs', 'bg-amber-50 text-amber-900' => $day->toDateString() < $today, 'bg-emerald-50 text-emerald-800' => $day->toDateString() === $today, 'bg-gray-100 text-gray-700' => $day->toDateString() > $today])>{{ Display::date($day) }}</span>
    </div>
    <ul class="mt-2 divide-y divide-gray-100">
        @foreach ($rows as $row)
            <li class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                <a href="{{ route('panel.vet_vaccines.show', $row) }}" class="min-w-0"><span class="block font-medium underline decoration-gray-300">{{ $row->name }}</span><span class="block text-gray-600">{{ $row->animal->label() }}</span></a>
                @if ($may)<a href="{{ route('panel.vet_vaccines.create', ['planned' => $row->id]) }}" class="btn-primary !py-2">{{ __('vet_vaccines.list.give') }}</a>@endif
            </li>
        @endforeach
    </ul>
    @if ($party->mobile && ($may || $sms !== null))<p class="mt-2 text-sm"><a href="tel:{{ $party->mobile }}" class="btn-link !px-0">{{ __('vet_vaccines.list.call') }}</a></p>@endif
    @if ($sms !== null)
        <details class="mt-2 text-sm"><summary class="cursor-pointer text-gray-700">{{ $sms->isTold() ? __('vet_sms.states.'.$sms->told->state) : __('vet_sms.list.tell') }}</summary>
            @php $words = $text($sms); $parts = \App\Modules\Sms\Support\SmsText::segments($words); @endphp
            <p class="mt-2 select-all rounded-lg bg-gray-50 px-3 py-2 text-gray-800" title="{{ __('vet_sms.list.copy') }}">{{ $words }}</p>
            <p class="mt-1 text-xs text-gray-600">{{ __('vet_sms.list.copy') }}</p>
            @if (! $sms->isTold())
                @if ($sms->told !== null)<p class="mt-2 text-xs text-rose-700">{{ __('vet_sms.states.failed') }}</p>@endif
                @if ($sms->noSms !== null)<p class="mt-2 text-xs text-gray-600">{{ __('vet_sms.why.'.$sms->noSms) }}</p>@endif
                <div class="mt-2 flex flex-wrap items-center gap-2">
                    @if ($sms->noSms === null)
                        <form method="POST" action="{{ route('panel.vet_sms.send', $party) }}">@csrf<input type="hidden" name="day" value="{{ $sms->day }}"><button type="submit" class="btn-secondary">{{ __('vet_sms.list.send', ['n' => Display::number($parts)]) }}</button></form>
                    @elseif ($sms->noSms === 'not_agreed')
                        <form method="POST" action="{{ route('panel.vet_sms.consent', $party) }}">@csrf<button type="submit" name="yes" value="1" class="btn-secondary">{{ __('vet_sms.list.agree') }}</button></form>
                    @endif
                    <form method="POST" action="{{ route('panel.vet_sms.told', $party) }}">@csrf<input type="hidden" name="day" value="{{ $sms->day }}"><button type="submit" class="btn-link">{{ __('vet_sms.list.told') }}</button></form>
                </div>
            @elseif ($sms->told->state === 'told')
                <form method="POST" action="{{ route('panel.vet_sms.untold', $party) }}" class="mt-2">@csrf @method('DELETE')<input type="hidden" name="day" value="{{ $sms->day }}"><button type="submit" class="btn-link !px-0">{{ __('vet_sms.list.untold') }}</button></form>
            @endif
            @if ($sms->agreed === true)<form method="POST" action="{{ route('panel.vet_sms.consent', $party) }}" class="mt-1">@csrf<button type="submit" name="yes" value="0" class="btn-link !px-0 text-gray-600">{{ __('vet_sms.list.no_more') }}</button></form>@endif
        </details>
    @endif
</li>
