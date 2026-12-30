{{-- M85.02 Fish moved to another pond. Added by hand (batch 47). Needs $batch, $card, $ponds, $waiting, $today, $formKey. --}}
@php use App\Support\Display; use Carbon\CarbonImmutable; $w = fn (string $k, array $v = []) => __('fish_cycles.'.$k, $v); $kinds = $card['kinds'] !== [] ? $card['kinds'] : [['id' => '', 'name' => __('livestock.kinds.fish'), 'alive' => max(0, $card['heads']->alive)]]; @endphp
<x-layouts.panel :title="$w('move.title')">
    <a href="{{ route('panel.fish_cycles.show', $batch) }}" class="btn-link !px-0">← {{ \App\Modules\FishCycles\Support\Cycles::name($batch) }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $w('move.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $w('move.help') }}</p>
    @if ($ponds === [])<p class="card max-w-2xl text-gray-600">{{ $w('move.none') }} <a href="{{ route('panel.fish_ponds.create') }}" class="underline">{{ __('fish_ponds.new') }}</a></p>
    @else
        @if (isset($waiting['fish']))<p class="mb-3 max-w-2xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('move.wait', ['day' => Display::date(CarbonImmutable::parse($waiting['fish']['until']))]) }}</p>@endif
        <form method="POST" action="{{ route('panel.fish_cycles.move', $batch) }}" class="card max-w-2xl space-y-4" novalidate>
            @csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            @foreach (['form_key', 'form', 'rows'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            <x-form.select name="to_unit_id" :label="$w('fields.to_unit_id')" :options="$ponds" required />
            <x-form.date name="done_on" :label="$w('fields.done_on')" :value="$today" :max="$today" required />
            @foreach ($kinds as $i => $k)
                <div class="grid grid-cols-2 gap-3 rounded-lg border border-gray-200 p-3"><p class="col-span-2 font-medium">{{ $k['name'] }} <span class="text-sm font-normal text-gray-600">({{ $w('now.about', ['n' => Display::quantity($k['alive'])]) }})</span></p>
                    <input type="hidden" name="rows[{{ $i }}][kind_id]" value="{{ $k['id'] }}">
                    <x-form.number :name="'rows['.$i.'][heads]'" :label="$w('fields.row_heads')" :decimals="0" class="text-lg" /><x-form.number :name="'rows['.$i.'][kg]'" :label="$w('fields.row_kg')" :decimals="3" /></div>
            @endforeach
            <x-form.text name="title" :label="$w('fields.title')" :help="$w('move.title_help')" maxlength="100" />
            <x-form.text name="note" :label="$w('fields.note')" maxlength="200" />
            <button type="submit" class="btn-primary">{{ $w('move.button') }}</button>
        </form>
    @endif
</x-layouts.panel>
