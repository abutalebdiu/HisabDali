{{-- M48.05 The fund a payment comes from or goes to; nothing at all where no fund is kept apart. ['selected' => ?id, 'help' => ?words, 'box' => class of the block]. The words follow the business (batch 31). When zakat would pay for something else, the page comes back with the box to tick. Batch 30. --}}
@php
    $fundBusiness = \App\Support\Access\CurrentBusiness::get();
    $fundOptions = $fundBusiness === null ? [] : \App\Modules\Funds\Support\Funds::options($fundBusiness, $selected ?? null);
    $fundPicked = (string) old('fund_id', $selected ?? '');
@endphp
@if ($fundOptions !== [])
    <div @class([$box ?? ''])>
        <label for="fund_id" class="label">{{ \App\Modules\Funds\Support\Funds::say('pick') }}</label>
        <select id="fund_id" name="fund_id" @class(['input', 'input-error' => $errors->has('fund_id')]) @error('fund_id') aria-invalid="true" aria-describedby="fund_id_error" @enderror>
            @foreach ($fundOptions as $fundKey => $fundName)<option value="{{ $fundKey }}" @selected($fundPicked === (string) $fundKey)>{{ $fundName }}</option>@endforeach
        </select>
        <p class="help">{{ $help ?? \App\Modules\Funds\Support\Funds::say('pick_help') }}</p>
        @error('fund_id')<p class="error" id="fund_id_error" role="alert">{{ $message }}</p>@enderror
        @if ($errors->has('fund_sure') || old('fund_sure'))
            <div class="mt-2 rounded-lg bg-amber-50 px-3 py-3 text-sm text-amber-900" role="alert">
                @error('fund_sure')<p>{{ $message }}</p>@enderror
                <label class="mt-2 flex items-center gap-2 font-medium"><input type="checkbox" name="fund_sure" value="1" class="h-5 w-5"> {{ \App\Modules\Funds\Support\Funds::say('sure') }}</label>
            </div>
        @endif
    </div>
@endif
