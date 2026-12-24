{{-- M51.01, M51.02 What a club asks more of a member (the kind) or a donor (from abroad or not). Needs $kind, $row (null for a new one). Included by community_people::form. Added by hand (batch 31). --}}
@php use App\Modules\ClubPeople\Support\ClubSettings; $cf = fn (string $k) => __('club_people.fields.'.$k); $ch = fn (string $k) => __('club_people.help.'.$k); $names = fn (string $list, array $keys) => collect($keys)->mapWithKeys(fn ($k) => [$k => __('club_people.'.$list.'.'.$k)])->all(); @endphp
@if ($kind === 'member')
    <div class="grid gap-4 sm:grid-cols-2"><x-form.select name="member_kind" :label="$cf('member_kind')" :value="$row?->member_kind" :options="$names('kinds', ClubSettings::KINDS)" :help="$ch('member_kind')" /><x-form.text name="member_kind_words" :label="$cf('member_kind_words')" :value="$row?->member_kind_words" maxlength="60" :help="$ch('member_kind_words')" /></div>
@else
    <div class="grid gap-4 sm:grid-cols-2">
        <div><label for="donor_from" class="label">{{ $cf('donor_from') }}</label><select id="donor_from" name="donor_from" class="input"><option value="">{{ __('club_people.abroad.none') }}</option>@foreach ($names('abroad', ClubSettings::ABROAD) as $key => $name)<option value="{{ $key }}" @selected((string) old('donor_from', $row?->donor_from) === $key)>{{ $name }}</option>@endforeach</select><p class="help">{{ $ch('donor_from') }}</p>@error('donor_from')<p class="error">{{ $message }}</p>@enderror</div>
        <x-form.text name="donor_country" :label="$cf('donor_country')" :value="$row?->donor_country" maxlength="60" :help="$ch('donor_country')" /></div>
@endif
