{{-- M74.03 Before SMS go to the guardians of who did not come: the words, what it takes, about whom. Written by hand (batch 44). Needs $s, $plan, $rows, $names, $open. --}}
@php
    use App\Modules\EduDays\Support\Attendance; use App\Modules\EduMessages\Support\GuardianSms; use App\Support\Access\Access; use App\Support\Display; $w = fn (string $k, array $v = []) => __('edu_days.tell.'.$k, $v); $p = $plan['preview'];
    $not = $rows->filter(fn ($r) => $plan['blocks'][$r->key] !== null);
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ $s->group->label() }}, {{ Display::date($s->day) }}. {{ $w('late') }}</p>
    <section class="card max-w-2xl space-y-3 text-sm">
        @if ($plan['ready'] === [])<p>{{ $w('nobody') }}</p>
        @else
            <p class="text-gray-600">{{ $w('example') }}:</p><p class="whitespace-pre-line rounded-lg bg-gray-50 px-3 py-2">{{ $plan['ready'][0]->body }}</p>
            <p class="text-base font-medium">{{ $w('cost', ['count' => Display::number($p['count']), 'segments' => Display::number($p['segments']), 'balance' => Display::number($p['balance'])]) }}</p>
            <p><span class="text-gray-600">{{ $w('whom') }}:</span> {{ collect($plan['ready'])->map(fn ($r) => Attendance::who($r->student, $names))->join(', ') }}</p>
            @if (! $p['enough'])<p class="text-amber-800">{{ __('edu_messages.errors.balance') }} @if (Access::allows('core.notification.sms.view'))<a href="{{ route('panel.sms.balance') }}" class="underline">{{ __('edu_messages.buy') }}</a>@endif</p>
            @elseif ($open)<form method="POST" action="{{ route('panel.coaching_days.tell.send', $s) }}">@csrf<input type="hidden" name="yes" value="1">@foreach ($plan['ready'] as $r)<input type="hidden" name="pick[]" value="{{ $r->key }}">@endforeach<button type="submit" class="btn-primary w-full sm:w-auto">{{ $w('send') }}</button></form>
            @else<p class="text-amber-800">{{ __('edu_messages.closed', GuardianSms::hourWords()) }}</p>@endif
        @endif
        @if ($not->isNotEmpty())<div><p class="text-gray-600">{{ $w('not') }}:</p><ul class="mt-1 divide-y divide-gray-100">@foreach ($not as $r)<li class="flex justify-between gap-3 py-1.5"><span>{{ Attendance::who($r->student, $names) }}</span><span class="text-gray-600">{{ $w('why.'.($r->older && $plan['blocks'][$r->key] === 'not_agreed' ? 'older' : $plan['blocks'][$r->key])) }}</span></li>@endforeach</ul></div>@endif
        <p><a href="{{ route('panel.coaching_days.lesson', ['group' => $s->group_id, 'day' => $s->day->toDateString(), 'from' => $s->from_time]) }}" class="underline">{{ $w('back') }}</a></p>
    </section>
</x-layouts.panel>
