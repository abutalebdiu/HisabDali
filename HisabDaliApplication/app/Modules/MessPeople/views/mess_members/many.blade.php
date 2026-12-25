{{-- M54.01 Ten people at once: a table on a wide screen, small cards on a phone. Needs $seats, $key, $today. Added by hand (batch 33). --}}
@php use App\Modules\MessPeople\Requests\ManyMembersRequest; use App\Modules\MessPeople\Support\MemberForm; use App\Support\Display; $w = fn (string $k) => __('mess_people.many.'.$k); $opens = MemberForm::opens(); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-2 text-xl font-semibold">{{ $w('title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $w('help') }}</p>
    <form method="POST" action="{{ route('panel.mess_members.many.store') }}" class="space-y-4" novalidate>
        @csrf <input type="hidden" name="form_key" value="{{ old('form_key', $key) }}">
        <div class="max-w-sm"><x-form.date name="joined_on" :label="$w('day')" :value="substr($today, 0, 8).'01'" :max="$today" required :help="$w('day_help')" /></div>
        @error('rows')<p class="error">{{ $message }}</p>@enderror
        @for ($i = 0; $i < ManyMembersRequest::ROWS; $i++)
            <div class="card grid gap-3 !p-3 sm:grid-cols-[2rem_1fr_1fr_1fr{{ $opens ? '_1fr_1fr' : '' }}]">
                <span class="self-center font-medium text-gray-500">{{ Display::number($i + 1) }}</span>
                <div><input type="text" name="rows[{{ $i }}][name]" value="{{ old("rows.$i.name") }}" class="input" maxlength="100" placeholder="{{ __('mess_members.fields.name') }}" aria-label="{{ __('mess_members.fields.name') }}">@error("rows.$i.name")<p class="error">{{ $message }}</p>@enderror @include('mess_people::partials.ask', ['field' => "rows.$i.name", 'name' => "rows[$i]"])</div>
                <div><input type="tel" name="rows[{{ $i }}][mobile]" value="{{ MemberForm::mobile(old("rows.$i.mobile")) }}" class="input" placeholder="{{ __('mess_members.fields.mobile') }}" aria-label="{{ __('mess_members.fields.mobile') }}">@error("rows.$i.mobile")<p class="error">{{ $message }}</p>@enderror @include('mess_people::partials.ask', ['field' => "rows.$i.mobile", 'name' => "rows[$i]"])</div>
                <div><select name="rows[{{ $i }}][seat_id]" class="input" aria-label="{{ __('mess_members.fields.seat_id') }}"><option value="">{{ __('mess_people.form.seat_none') }}</option>@foreach ($seats as $id => $label)<option value="{{ $id }}" @selected(old("rows.$i.seat_id") === $id)>{{ $label }}</option>@endforeach</select>@error("rows.$i.seat_id")<p class="error">{{ $message }}</p>@enderror</div>
                @if ($opens)
                    <div><input type="text" inputmode="decimal" name="rows[{{ $i }}][opening]" value="{{ old("rows.$i.opening") }}" class="input" placeholder="{{ __('mess_people.fields.opening') }}" aria-label="{{ __('mess_people.fields.opening') }}">@error("rows.$i.opening")<p class="error">{{ $message }}</p>@enderror</div>
                    <div><select name="rows[{{ $i }}][opening_side]" class="input" aria-label="{{ __('mess_people.fields.opening_side') }}">@foreach ((array) __('mess_people.form.side') as $side => $label)<option value="{{ $side }}" @selected(old("rows.$i.opening_side") === $side)>{{ $label }}</option>@endforeach</select></div>
                @endif
            </div>
        @endfor
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ $w('save') }}</button><a href="{{ route('panel.mess_members.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
