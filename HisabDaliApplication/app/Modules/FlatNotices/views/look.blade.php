{{-- M50.05 Before an SMS goes: to whom, the words, what it takes. Needs $plan, $action, $back, $keep (hidden fields), $open. Added by hand (batch 31). --}}
@php use App\Support\Access\Access; use App\Support\Display; $w = fn (string $k, array $v = []) => __('flat_notices.sms.'.$k, $v); $p = $plan['preview']; @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <section class="card max-w-2xl space-y-3 text-sm">
        @if ($plan['ready'] === [])<p>{{ $w('nobody') }}</p>
        @else
            <p class="text-gray-600">{{ $w('example') }}:</p><p class="whitespace-pre-line rounded-lg bg-gray-50 px-3 py-2">{{ $plan['ready'][0]['body'] }}</p>
            <p class="font-medium">{{ $w('cost', ['count' => Display::number($p['count']), 'segments' => Display::number($p['segments']), 'balance' => Display::number($p['balance'])]) }}</p>
            <p class="text-gray-600">{{ collect($plan['ready'])->map(fn ($r) => $r['party']->name)->join(', ') }}</p>
            @if (! $p['enough'])<p class="text-amber-800">{{ __('flat_notices.errors.sms_balance') }} @if (Access::allows('core.notification.sms.view'))<a href="{{ route('panel.sms.balance') }}" class="underline">{{ $w('buy') }}</a>@endif</p>
            @elseif ($open)<form method="POST" action="{{ $action }}">@csrf<input type="hidden" name="yes" value="1">@foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach @foreach ($plan['ready'] as $r)<input type="hidden" name="pick[]" value="{{ $r['party']->getKey() }}">@endforeach<button type="submit" class="btn-primary">{{ $w('send') }}</button></form>
            @else<p class="text-amber-800">{{ $w('closed') }}</p>@endif
        @endif
        <p><a href="{{ $back }}" class="underline">{{ $w('again') }}</a></p>
    </section>
</x-layouts.panel>
