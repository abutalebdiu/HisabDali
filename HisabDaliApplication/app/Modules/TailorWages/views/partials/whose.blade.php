{{-- M62.04 "কার মজুরি ঠিক করুন": pieces that are ready with only a name, or with none. Needs $names, $nobody, $people (id => name). Added by hand (batch 38). --}}
@php use App\Support\Display; @endphp
@if ($names !== [] || $nobody !== [])
    <section class="card mb-4 max-w-3xl border-amber-300 bg-amber-50"><h2 class="font-semibold">{{ __('tailor_wages.whose.title') }}</h2><p class="help">{{ __('tailor_wages.whose.help') }}</p>
        @error('party_id')<p class="error">{{ $message }}</p>@enderror
        @foreach ($names as $name => $n)
            <form method="POST" action="{{ route('panel.tailor_wages.give') }}" class="mt-3 flex flex-wrap items-end gap-2">@csrf<input type="hidden" name="worker" value="{{ $name }}">
                <div class="min-w-0 flex-1"><label class="label" for="whose_{{ $loop->index }}">{{ __('tailor_wages.whose.name', ['name' => $name, 'n' => Display::number($n)]) }}</label><select id="whose_{{ $loop->index }}" name="party_id" class="input"><option value="">{{ __('ui.select_one') }}</option>@foreach ($people as $id => $who)<option value="{{ $id }}">{{ $who }}</option>@endforeach</select></div>
                <button type="submit" class="btn-secondary">{{ __('tailor_wages.buttons.his') }}</button></form>
        @endforeach
        @if ($nobody !== [])
            <form method="POST" action="{{ route('panel.tailor_wages.give') }}" class="mt-3">@csrf<p class="label">{{ __('tailor_wages.whose.nobody', ['n' => Display::number(count($nobody))]) }}</p>
                <div class="flex flex-wrap gap-2">@foreach (array_slice($nobody, 0, 60) as $p)<label class="flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm tabular-nums"><input type="checkbox" name="pieces[]" value="{{ $p->piece_id }}" class="h-5 w-5 rounded border-gray-300 text-emerald-600">{{ Display::digits($p->tag) }}</label>@endforeach</div>
                <div class="mt-2 flex flex-wrap items-end gap-2"><div class="min-w-0 flex-1"><label class="label" for="whose_none">{{ __('tailor_wages.whose.who') }}</label><select id="whose_none" name="party_id" class="input"><option value="">{{ __('ui.select_one') }}</option>@foreach ($people as $id => $who)<option value="{{ $id }}">{{ $who }}</option>@endforeach</select></div><button type="submit" class="btn-secondary">{{ __('tailor_wages.buttons.his') }}</button></div></form>
        @endif
    </section>
@endif
