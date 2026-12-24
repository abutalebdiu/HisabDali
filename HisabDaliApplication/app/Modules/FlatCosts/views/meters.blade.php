{{-- M50.03 What the sub-meters of flats used, as single dues of those flats (/panel/flat_costs/meters). Needs $rows, $flats, $today. Added by hand (batch 31). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $w = fn (string $k, array $v = []) => __('flat_costs.'.$k, $v); $ticks = array_map(strval(...), (array) old('pick', [])); $first = old('day') === null; @endphp
<x-layouts.panel :title="$w('meters.page')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('meters.page') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('meters.help') }}</p>
    @include('flat_costs::partials.nav', ['at' => 'meters'])
    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-700">{{ $w('meters.none') }} <a href="{{ route('panel.meters.index') }}" class="underline">{{ $w('meters.all') }}</a></p>
    @else
        <form method="POST" action="{{ route('panel.flat_costs.meters.store') }}" class="max-w-3xl" novalidate>@csrf
            @foreach (['form', 'pick', 'flat'] as $box)@error($box)<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror @endforeach
            <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($rows as $r)
                @php $m = $r->reading; $id = (string) $m->getKey(); $can = (int) $m->estimate_paisa > 0; @endphp
                <li class="px-4 py-3"><label class="flex items-start gap-3"><input type="checkbox" name="pick[]" value="{{ $id }}" class="mt-0.5 h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" @checked($can && ($first ? $r->flat_id !== null : in_array($id, $ticks, true))) @disabled(! $can)>
                    <span class="min-w-0 flex-1"><span class="block font-medium">{{ $m->meter->optionLabel() }}</span><span class="block text-gray-600">{{ Display::date($m->reading_on) }} · {{ Display::digits(str_contains((string) $m->units_used, '.') ? rtrim(rtrim((string) $m->units_used, '0'), '.') : (string) $m->units_used) }} {{ $m->meter->unitLabel() }}</span></span>
                    <strong class="shrink-0 tabular-nums">{{ $can ? Money::show((int) $m->estimate_paisa) : '' }}</strong></label>
                    @if ($can)<div class="mt-2 pl-9"><select name="flat[{{ $id }}]" class="input max-w-xs" aria-label="{{ $w('fields.flat') }}"><option value="">{{ $w('meters.which') }}</option>@foreach ($flats as $flatId => $name)<option value="{{ $flatId }}" @selected((string) old('flat.'.$id, $r->flat_id ?? '') === (string) $flatId)>{{ $name }}</option>@endforeach</select></div>
                    @else<p class="mt-1 pl-9 text-amber-800">{{ $w('meters.no_price') }} @if (Access::allows('core.ledger.meter.update'))<a href="{{ route('panel.meters.edit', $m->meter_id) }}" class="underline">{{ $w('meters.set_price') }}</a>@endif</p>@endif
                    @error('flat.'.$id)<p class="error pl-9" role="alert">{{ $message }}</p>@enderror</li>
            @endforeach</ul>
            <div class="mt-3 max-w-xs"><x-form.date name="day" :label="$w('fields.ask_day')" :value="$today" required /></div>
            <button type="submit" class="btn-primary mt-3 w-full sm:w-auto">{{ $w('meters.button') }}</button>
        </form>
    @endif
</x-layouts.panel>
