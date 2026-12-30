{{-- M85.03 Which pond and, where several kinds are in one, which fish. Needs $cycles (running, with kinds), $chosen (id or null). Works without javascript: a fish of another pond is refused. Added by hand (batch 47). --}}
@php
    use App\Modules\FishDaily\Support\Ponds;
    $kinds = $cycles->filter(fn ($b) => $b->kinds->count() > 1); $picked = old('kind_id'); $picked = is_string($picked) ? $picked : null;
@endphp
<x-form.select name="batch" :label="__('fish_daily.fields.batch')" :options="$cycles->mapWithKeys(fn ($b) => [(string) $b->getKey() => Ponds::name($b)])->all()" :value="$chosen ?? ($cycles->count() === 1 ? (string) $cycles->first()->getKey() : null)" required />
@if ($kinds->isNotEmpty())
    <div><label class="label" for="kind_id">{{ __('fish_daily.fields.kind_id') }}</label>
        <select id="kind_id" name="kind_id" class="input"><option value="">{{ __('fish_daily.weights.all_kinds') }}</option>@foreach ($kinds as $b)<optgroup label="{{ $b->unit->asset->name }}">@foreach ($b->kinds as $k)<option value="{{ $k->getKey() }}" @selected($picked === (string) $k->getKey())>{{ $k->name }}</option>@endforeach</optgroup>@endforeach</select>
        @error('kind_id')<p class="error">{{ $message }}</p>@enderror</div>
@endif
