{{-- M73.03 Before an SMS goes: the words, what it takes, to whom. Needs $house, $plan, $open, $action, $back. Added by hand (batch 43). --}}
@php use App\Modules\EduMessages\Support\GuardianSms; use App\Support\Access\Access; use App\Support\Display; $w = fn (string $k, array $v = []) => __('edu_messages.'.$k, $v); $p = $plan['preview']; @endphp
<x-layouts.panel :title="$w('look.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w('look.title') }}</h1>
    <section class="card max-w-2xl space-y-3 text-sm">
        @if ($plan['ready'] === [])<p>{{ $w('errors.nobody') }}</p>
        @else
            <p class="text-gray-600">{{ $w('look.example') }}:</p><p class="whitespace-pre-line rounded-lg bg-gray-50 px-3 py-2">{{ $plan['ready'][0]->body }}</p>
            <p class="text-base font-medium">{{ $w('look.cost', ['count' => Display::number($p['count']), 'segments' => Display::number($p['segments']), 'balance' => Display::number($p['balance'])]) }}</p>
            <p><span class="text-gray-600">{{ $w('look.whom') }}:</span> {{ collect($plan['ready'])->map(fn ($r) => $r->party->name)->join(', ') }}</p>
            @if (! $p['enough'])<p class="text-amber-800">{{ $w('errors.balance') }} @if (Access::allows('core.notification.sms.view'))<a href="{{ route('panel.sms.balance') }}" class="underline">{{ $w('buy') }}</a>@endif</p>
            @elseif ($open)<form method="POST" action="{{ $action }}">@csrf<input type="hidden" name="yes" value="1">@foreach ($plan['ready'] as $r)<input type="hidden" name="pick[]" value="{{ $r->party->getKey() }}">@endforeach<button type="submit" class="btn-primary w-full sm:w-auto">{{ $w('look.send') }}</button></form>
            @else<p class="text-amber-800">{{ $w('closed', GuardianSms::hourWords()) }}</p>@endif
        @endif
        <p><a href="{{ $back }}" class="underline">{{ $w('look.back') }}</a></p>
    </section>
</x-layouts.panel>
