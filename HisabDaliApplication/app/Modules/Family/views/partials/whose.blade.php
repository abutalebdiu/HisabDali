{{-- M53.02 "Whose cost is it": the field family_for of any form that writes an expense of a family (read it with FamilyCosts::readFor). Prints nothing without M53. Optional: $forId (a member chosen before). Added by hand (batch 32). --}}
@php
    $familyBusiness = \App\Support\Access\CurrentBusiness::get();
    $familyMine = \App\Modules\Family\Support\Family::on($familyBusiness) ? \App\Modules\Family\Support\FamilyRights::mine() : null;
@endphp
@if ($familyMine?->writes())
    @php
        $familyPick = $familyMine->seesAll()
            ? \App\Modules\Family\Support\Members::options($familyBusiness, \Illuminate\Support\Str::isUuid($forId ?? null) ? $forId : null)
            : [$familyMine->memberId() => __('family.costs.mine')];
        $familyChosen = old('family_for', $forId ?? ($familyMine->seesShared() ? 'common' : $familyMine->memberId()));
    @endphp
    <fieldset class="mb-4">
        <legend class="label">{{ __('family.costs.whose') }}</legend>
        <div class="flex flex-wrap gap-2">
            @if ($familyMine->seesShared())
                <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-2"><input type="radio" name="family_for" value="common" @checked($familyChosen === 'common')> {{ __('family.costs.common') }}</label>
            @endif
            @foreach ($familyPick as $familyId => $familyName)
                <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-2"><input type="radio" name="family_for" value="{{ $familyId }}" @checked($familyChosen === $familyId)> {{ $familyName }}</label>
            @endforeach
        </div>
        @error('family_for')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
    </fieldset>
@endif
