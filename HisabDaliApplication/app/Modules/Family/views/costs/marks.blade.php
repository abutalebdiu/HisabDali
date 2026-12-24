{{-- M53.02 Say for many entries at once whose cost they were. Needs $rows, $month, $all, $names, $label, $before, $after. Added by hand (batch 32). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $w = fn (string $k) => __('family.marking.'.$k); $with = $all ? ['all' => 1] : []; @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-1 text-xl font-semibold">{{ $w('title') }}</h1><p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $w('intro') }}</p>
    @include('family::partials.months', ['route' => 'panel.family_costs.marks'])
    <p class="mb-3"><a class="btn-link !px-0" href="{{ route('panel.family_costs.marks', ['month' => $month] + ($all ? [] : ['all' => 1])) }}">{{ $w($all ? 'only_open' : 'show_all') }}</a></p>
    @if ($rows === [])<p class="card max-w-2xl text-gray-600">{{ $w('none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.family_costs.marks.store') }}" class="card max-w-2xl">@csrf<input type="hidden" name="month" value="{{ $month }}">@if ($all)<input type="hidden" name="all" value="1">@endif
            <ul class="mb-4 divide-y divide-gray-100">@foreach ($rows as $r)<li><label class="flex cursor-pointer items-start gap-3 py-2"><input type="checkbox" name="vouchers[]" value="{{ $r['id'] }}" class="mt-1"><span class="flex-1"><span class="flex justify-between gap-3"><span class="font-medium">{{ $r['heads'] }}</span><span>{{ Money::show($r['paisa']) }}</span></span><span class="block text-sm text-gray-600">{{ Display::date($r['day']) }}@if ($r['marked']) · {{ $r['member_id'] === null ? __('family.costs.common') : ($names[$r['member_id']] ?? '') }}@endif @if ($r['words']) · {{ $r['words'] }}@endif</span></span></label></li>@endforeach</ul>
            @error('vouchers')<p class="error">{{ $message }}</p>@enderror
            @include('family::partials.whose')
            <button type="submit" class="btn-primary">{{ $w('save') }}</button></form>
    @endif
</x-layouts.panel>
