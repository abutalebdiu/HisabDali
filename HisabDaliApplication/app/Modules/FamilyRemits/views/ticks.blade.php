{{-- M53.04 Which entries of a month were paid from money from abroad. Needs $month, $rows, $first, $left, $label, $before, $after. Added by hand (batch 33). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $w = fn (string $k, array $v = []) => __('family_remits.'.$k, $v); @endphp
<x-layouts.panel :title="$w('tick_title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.family_remits.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="mb-1 text-xl font-semibold">{{ $w('tick_title') }}</h1><p class="mb-3 text-sm text-gray-600">{{ $w('tick_help') }}</p>
    <p class="mb-3 font-medium">{{ $w('left_all') }}: {{ Money::show($left) }}</p>
    @include('family::partials.months', ['route' => 'panel.family_remits.ticks', 'with' => []])
    @error('vouchers')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror
    @if ($first === null)<p class="card max-w-2xl">{{ $w('nothing_left') }}</p>
    @elseif ($rows === [])<p class="card max-w-2xl">{{ $w('nothing_to_tick') }}</p>
    @else
        <form method="POST" action="{{ route('panel.family_remits.ticks.store') }}" class="card max-w-2xl">@csrf<input type="hidden" name="month" value="{{ $month }}">
            <ul class="divide-y divide-gray-100">@foreach ($rows as $r)<li><label class="flex cursor-pointer items-start gap-3 py-3"><input type="checkbox" name="vouchers[]" value="{{ $r['id'] }}" class="mt-1 h-5 w-5"><span class="min-w-0 flex-1"><span class="flex justify-between gap-3"><span class="font-medium">{{ $r['heads'] }}</span><span class="font-semibold">{{ Money::show($r['open']) }}</span></span>
                <span class="block text-sm text-gray-600">{{ Display::date($r['day']) }}@if ($r['words']) · {{ $r['words'] }}@endif @if ($r['open'] !== $r['paisa']) · {{ $w('part_of', ['sum' => Money::show($r['paisa'])]) }}@endif</span></span></label></li>@endforeach</ul>
            <button type="submit" class="btn-primary mt-3 px-5 py-3 text-base">{{ $w('tick_save') }}</button></form>
    @endif
</x-layouts.panel>
