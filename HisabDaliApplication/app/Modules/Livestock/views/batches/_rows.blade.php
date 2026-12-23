{{-- M30.02 Lines of what came: kind of fish, number, weight. Needs $pond, $rows, $open. Added by hand (batch 25). --}}
@php $filled = collect((array) old('rows', []))->keys()->map(fn ($i) => (int) $i)->max(); @endphp
@if ($pond)<p class="help">{{ __('livestock.help.fish_rows') }}</p>@endif
@error('rows')<p class="error" role="alert">{{ $message }}</p>@enderror
@foreach ([[0, min($open, $rows)], [$open, $rows]] as [$from, $until])
    @continue($from >= $until)
    @if ($from > 0)<details @if ($filled !== null && $filled >= $from) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">+ {{ __('livestock.batch_add') }}</summary>@endif
    <div class="space-y-3 @if ($from > 0) mt-3 @endif">
        @for ($i = $from; $i < $until; $i++)
            <div @class(['grid gap-3', 'grid-cols-2 border-b border-gray-100 pb-3 sm:grid-cols-4' => $pond, 'sm:grid-cols-2' => ! $pond])>
                @if ($pond)<div class="col-span-2 sm:col-span-1"><x-form.text name="rows[{{ $i }}][name]" :label="__('livestock.fields.fish_name')" maxlength="60" /></div>@endif
                <x-form.number name="rows[{{ $i }}][heads]" :label="__('livestock.fields.heads')" :decimals="0" />
                <x-form.number name="rows[{{ $i }}][kg]" :label="__('livestock.fields.kg')" :decimals="3" />
                @if ($pond)<x-form.number name="rows[{{ $i }}][per_kg]" :label="__('livestock.fields.per_kg')" />@endif
            </div>
        @endfor
    </div>
    @if ($from > 0)</details>@endif
@endforeach
