{{-- M53.04 Money sent from abroad: what is left, and every one that came. Needs $all, $count, $remits, $left, $unnamed, $records, $manages, $tick. Added by hand (batch 33). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable; $w = fn (string $k, array $v = []) => __('family_remits.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-3 text-xl font-semibold">{{ $w('title') }}</h1>
    <div class="mb-4 flex flex-wrap gap-2">
        @if ($records)<a href="{{ route('panel.family_remits.create') }}" class="btn-primary px-5 py-3 text-base">{{ $w('write') }}</a>
            @if ($left > 0)<a href="{{ route('panel.family_remits.ticks') }}" class="btn-secondary px-5 py-3 text-base">{{ $w('tick_many') }}</a>@endif @endif
        @if ($count > 0)<a href="{{ route('panel.family_remits.report') }}" class="btn-secondary px-5 py-3 text-base">{{ $w('report') }}</a>@endif
    </div>
    @if ($count === 0)
        <div class="card max-w-2xl"><p>{{ $w('none') }}</p><p class="mt-2 text-gray-600">{{ $w('none_why') }}</p></div>
    @else
        <section class="card mb-4 max-w-2xl"><p class="text-sm text-gray-600">{{ $w('left_all') }}</p><p class="text-2xl font-semibold">{{ Money::show($left) }}</p><p class="help">{{ $w('left_help') }}</p></section>
        <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('list') }}</h2>
            <ul class="mt-1 divide-y divide-gray-100">
                @foreach ($all as $r)
                    @php $remit = $remits[$r['id']]; $part = $r['came'] > 0 ? min(100, intdiv($r['used'] * 100, $r['came'])) : 0; @endphp
                    <li class="py-3"><a href="{{ route('panel.family_remits.show', $r['id']) }}" class="block">
                        <span class="flex justify-between gap-3"><span class="font-medium">{{ $remit->sender() ?? $w('no_sender') }}</span><span class="font-semibold">{{ Money::show($r['came']) }}</span></span>
                        <span class="mt-1 block h-2 overflow-hidden rounded-full bg-gray-200" aria-hidden="true"><span class="block h-2 rounded-full bg-emerald-600" style="width: {{ $part }}%"></span></span>
                        <span class="mt-1 flex flex-wrap justify-between gap-x-3 text-sm text-gray-600"><span>{{ Display::date(CarbonImmutable::parse($r['day'])) }}@if ($remit->way()) · {{ $w('ways.'.$remit->way()) }}@endif</span><span>{{ $w('left') }}: {{ Money::show($r['left']) }}</span></span></a></li>
                @endforeach
            </ul>
            @if ($count > count($all))<p class="help">{{ $w('older') }} <a class="btn-link !px-0" href="{{ route('panel.family_remits.report') }}">{{ $w('report') }}</a></p>@endif
        </section>
    @endif
    @if ($unnamed !== [])
        <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ $w('unnamed') }}</h2><p class="help">{{ $w('unnamed_help') }}</p>
            <ul class="mt-1 divide-y divide-gray-100">@foreach ($unnamed as $u)<li class="flex items-center justify-between gap-3 py-2 text-sm"><span>{{ Display::date(CarbonImmutable::parse($u['day'])) }} · {{ Money::show($u['paisa']) }}</span>
                @if ($records)<form method="POST" action="{{ route('panel.family_remits.adopt') }}">@csrf<input type="hidden" name="voucher" value="{{ $u['id'] }}"><button type="submit" class="btn-secondary">{{ $w('say_who') }}</button></form>@endif</li>@endforeach</ul></section>
    @endif
    @if ($manages && $count > 0)
        <form method="POST" action="{{ route('panel.family_remits.setting') }}" class="card max-w-2xl">@csrf
            <label class="flex items-start gap-2"><input type="checkbox" name="remit_tick" value="1" class="mt-1" @checked($tick)> <span>{{ $w('setting') }}<span class="help block">{{ $w('setting_help') }}</span></span></label><button type="submit" class="btn-secondary mt-2">{{ __('ui.save') }}</button></form>
    @endif
</x-layouts.panel>
