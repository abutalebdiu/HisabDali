{{-- M27.03 What the own land needs, out of the entry's own dose. Needs $entry, $plots, $plot, $area, $areaWrong, $typed, $print. Added by hand (batch 25). --}}
@php use App\Modules\FarmKnowledge\Support\Reckoner; use App\Support\Display; @endphp
<section class="card mt-4 !p-4" id="reckoner">
    <h2 class="font-semibold">{{ __('farm_knowledge.reckon.title') }}</h2>
    @unless ($print)
        <form method="GET" action="{{ route('panel.farm_knowledge.show', $entry) }}#reckoner" class="mt-3 grid gap-3 sm:grid-cols-3">
            @if ($plots->isNotEmpty())
                <div><label for="plot" class="label">{{ __('farm_knowledge.reckon.plot') }}</label><select id="plot" name="plot" class="input"><option value="">{{ __('farm_knowledge.reckon.plot_none') }}</option>@foreach ($plots as $p)<option value="{{ $p->getKey() }}" @selected($plot?->is($p))>{{ $p->name }} ({{ __('farm_knowledge.reckon.land', ['area' => Display::quantity($p->area_dec)]) }})</option>@endforeach</select></div>
            @endif
            <div><label for="area" class="label">{{ __('farm_knowledge.reckon.area') }}</label><input type="text" inputmode="decimal" id="area" name="area" value="{{ $typed }}" maxlength="12" class="input">@if ($areaWrong)<p class="error" role="alert">{{ __('farm_knowledge.reckon.wrong') }}</p>@endif</div>
            <div class="self-end"><button type="submit" class="btn-primary">{{ __('farm_knowledge.reckon.button') }}</button></div>
        </form>
    @endunless
    @if ($area !== null)
        <p class="mt-3 font-medium">{{ __('farm_knowledge.reckon.land', ['area' => Display::quantity($area)]) }}@if ($plot && $typed === '') ({{ $plot->name }})@endif</p>
        @foreach ($entry->treatments as $treatment)
            @continue(! $treatment->hasDose())
            @php $sum = Reckoner::of($treatment, $area); @endphp
            <div class="mt-2 rounded-lg bg-emerald-50 px-4 py-3 text-sm">
                <p class="font-semibold">{{ $treatment->ingredient }}</p>
                @if ($sum === null)
                    <p>{{ __('farm_knowledge.reckon.no_fit') }}</p>
                @else
                    <p class="text-base">{{ __('farm_knowledge.reckon.medicine') }}: <strong>{{ $sum['amount'] }}</strong>@if ($sum['water']), {{ __('farm_knowledge.reckon.water') }}: <strong>{{ $sum['water'] }}</strong>@endif</p>
                    <p class="mt-1 text-gray-700">{{ __('farm_knowledge.reckon.sum') }}:</p>
                    @foreach ($sum['sums'] as $line)<p class="text-gray-700">{{ $line }}</p>@endforeach
                @endif
            </div>
        @endforeach
        <p class="help mt-2">{{ __('farm_knowledge.reckon.note') }}</p>
    @endif
</section>
