{{-- M67.05 "কে বানিয়েছেন লেখা নেই": batches without a maker, filled in one go. Needs $nobody (BakeBatch), $names (id => name). Added by hand (batch 40). --}}
@php use App\Support\Display; @endphp
@if ($nobody->isNotEmpty())
    <section class="card mb-4 max-w-3xl border-amber-300 bg-amber-50"><h2 class="font-semibold">{{ __('baker_wages.whose.title', ['n' => Display::number($nobody->count())]) }}</h2><p class="help">{{ __('baker_wages.whose.help') }}</p>
        @foreach (['party_id', 'batches'] as $f)@error($f)<p class="error">{{ $message }}</p>@enderror @endforeach
        @if ($names === [])<p class="mt-2 text-sm">{{ __('baker_wages.whose.no_names') }}</p>
        @else
            <form method="POST" action="{{ route('panel.baker_wages.give') }}" class="mt-2">@csrf
                <ul class="divide-y divide-amber-100">@foreach ($nobody as $b)<li class="flex items-center justify-between gap-3 py-1.5 text-sm"><label class="flex min-w-0 flex-1 items-center gap-3"><input type="checkbox" name="batches[]" value="{{ $b->getKey() }}" class="h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" @checked(in_array((string) $b->getKey(), (array) old('batches', []), true))><span class="min-w-0"><span class="font-medium">{{ $b->item?->name }}</span> {{ Display::quantity($b->qty) }} {{ $b->item?->unitSymbol() }} <span class="text-gray-600">· {{ Display::date($b->day) }}</span></span></label><a href="{{ route('panel.baker_wages.batch', $b) }}" class="btn-link shrink-0 !px-0">{{ __('baker_wages.buttons.divide') }}</a></li>@endforeach</ul>
                <div class="mt-2 flex flex-wrap items-end gap-2"><div class="min-w-0 flex-1"><label class="label" for="whose_none">{{ __('baker_wages.whose.who') }}</label><select id="whose_none" name="party_id" class="input"><option value="">{{ __('ui.select_one') }}</option>@foreach ($names as $id => $who)<option value="{{ $id }}">{{ $who }}</option>@endforeach</select></div><button type="submit" class="btn-secondary">{{ __('baker_wages.buttons.his') }}</button></div></form>
        @endif
    </section>
@endif
