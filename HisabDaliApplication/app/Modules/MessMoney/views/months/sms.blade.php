{{-- M54.06 The account of a finished month by SMS: choose, look at words and cost, say yes. Needs $people, $plan (null before the look), $on, $open, $hours and the month. Added by hand (batch 33). --}}
@php use App\Support\Access\Access; use App\Support\Display; $w = fn (string $k, array $v = []) => __('mess_money.sms.'.$k, $v); $p = $plan['preview'] ?? null; @endphp
<x-layouts.panel :title="$w('title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mess_months.show', $month) }}" class="btn-link !px-0">← {{ __('mess_money.months.paper', ['month' => $label]) }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $w('title') }} · {{ $label }}</h1><p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $w('help') }}</p>
    @foreach (['pick', 'pick.*', 'form'] as $f)@error($f)<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @if (! $on)<p class="card max-w-2xl">{{ $w('off') }} <a class="underline" href="{{ route('panel.mess_ways.edit') }}">{{ __('mess_money.nav.ways') }}</a></p>
    @else
        @unless ($open)<p class="mb-3 max-w-2xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('closed_hours', ['from' => Display::number($hours[0]), 'until' => Display::number($hours[1] > 12 ? $hours[1] - 12 : $hours[1])]) }}</p>@endunless
        @if ($plan !== null)
            <section class="card max-w-2xl space-y-3 text-sm">@if ($plan['ready'] === [])<p>{{ $w('nobody') }}</p>
                @else
                    <p class="text-gray-600">{{ $w('example') }}:</p><p class="rounded-lg bg-gray-50 px-3 py-2">{{ $plan['ready'][0]['body'] }}</p>
                    <p class="font-medium">{{ $w('cost', ['count' => Display::number($p['count']), 'segments' => Display::number($p['segments']), 'balance' => Display::number($p['balance'])]) }}</p>
                    <p class="text-gray-600">{{ collect($plan['ready'])->map(fn ($r) => $r['member']->name())->join(', ') }}</p>
                    @if (! $p['enough'])<p class="text-amber-800">{{ $w('not_enough') }} @if (Access::allows('core.notification.sms.view'))<a href="{{ route('panel.sms.balance') }}" class="underline">{{ $w('buy') }}</a>@endif</p>
                    @elseif ($open)<form method="POST" action="{{ route('panel.mess_months.sms.send', $month) }}">@csrf<input type="hidden" name="yes" value="1">@foreach ($plan['ready'] as $r)<input type="hidden" name="pick[]" value="{{ $r['member']->getKey() }}">@endforeach<button type="submit" class="btn-primary">{{ $w('send') }}</button></form>@endif
                @endif</section>
        @else
            <form method="POST" action="{{ route('panel.mess_months.sms.send', $month) }}" class="max-w-2xl">@csrf
                <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($people as $m)<li><label class="flex items-center gap-3 px-4 py-3"><input type="checkbox" name="pick[]" value="{{ $m['member']->getKey() }}" class="h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" @checked($m['block'] === null) @disabled($m['block'] !== null)><span class="min-w-0 flex-1">{{ $m['member']->name() }}</span>@if ($m['block'])<span class="text-xs text-gray-600">{{ $w('blocks.'.$m['block']) }}</span>@endif</label></li>@endforeach</ul>
                @if (collect($people)->contains(fn ($m) => $m['block'] === null))<button type="submit" class="btn-primary mt-3">{{ $w('look') }}</button>@else<p class="mt-3 text-sm text-amber-800">{{ $w('nobody') }}</p>@endif</form>
        @endif
    @endif
</x-layouts.panel>
