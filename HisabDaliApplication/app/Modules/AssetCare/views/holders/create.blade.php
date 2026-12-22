{{-- M33.04 Give an asset to somebody or hand it over (/panel/asset_holders/create). Needs $asset, $assets, $current, $people, $person, $drivers, $kind, $meter. Added by hand (batch 21). --}}
@php use App\Modules\AssetCare\Support\Holders; @endphp
<x-layouts.panel :title="__('asset_care.holders.'.($current ? 'hand_over' : 'give'))">
    <a href="{{ route('panel.asset_holders.index') }}" class="btn-link !px-0">← {{ __('asset_care.holders.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('asset_care.holders.'.($current ? 'hand_over' : 'give')) }}@if ($asset): {{ $asset->label() }}@endif</h1>
    @if ($asset === null)
        @if ($assets === [])<div class="card max-w-3xl text-sm text-gray-600">{{ __('asset_care.no_assets') }} @allowed('core.asset.asset.create')<a href="{{ route('panel.assets.create') }}" class="btn-link">{{ __('asset_care.add_asset') }}</a>@endallowed</div>
        @else
            <form method="GET" action="{{ route('panel.asset_holders.create') }}" class="card max-w-xl space-y-4">
                <x-form.select name="asset" :label="__('asset_care.pick_asset')" :options="$assets" required />
                @if ($person)<input type="hidden" name="person" value="{{ $person }}">@endif
                <button type="submit" class="btn-primary">{{ __('asset_care.next') }}</button>
            </form>
        @endif
    @else
        <form method="POST" action="{{ route('panel.asset_holders.store') }}" class="card max-w-3xl space-y-4" novalidate>
            @csrf
            <input type="hidden" name="asset_id" value="{{ $asset->getKey() }}">
            <input type="hidden" name="current" value="{{ $current?->getKey() }}">
            @if ($current)<p class="rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-900">{{ __('asset_care.holders.now_with', ['name' => $current->personName(), 'time' => Holders::time($current->from_at)]) }}</p>@endif
            @error('asset_id')<p class="error" role="alert">{{ $message }}</p>@enderror
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label for="person" class="label">{{ __('asset_care.fields.person') }} <span class="text-red-600">*</span></label>
                    <select id="person" name="person" @class(['input', 'input-error' => $errors->has('person')])>
                        <option value="">{{ __('ui.select_one') }}</option>
                        @foreach ($people as $group => $names)<optgroup label="{{ __('asset_care.groups.'.$group) }}">@foreach ($names as $key => $name)<option value="{{ $key }}" @selected(old('person', $person) === $key)>{{ $name }}</option>@endforeach</optgroup>@endforeach
                    </select>
                    @error('person')<p class="error">{{ $message }}</p>@enderror
                    @allowed('core.party.party.create')<p class="help"><a href="{{ route('panel.parties.create') }}" class="underline">+ {{ __('asset_care.groups.others') }}</a></p>@endallowed
                </div>
                @include('asset_care::holders._facts')
            </div>
            @if ($drivers !== [])
                <div class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">
                    @error('duty_seen')<p class="error !mt-0">{{ $message }}</p>@enderror
                    <label class="flex items-start gap-2"><input type="checkbox" name="duty_seen" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300"> <span>{{ __('asset_care.holders.duty_ask', ['names' => implode(', ', $drivers)]) }}</span></label>
                </div>
            @endif
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
