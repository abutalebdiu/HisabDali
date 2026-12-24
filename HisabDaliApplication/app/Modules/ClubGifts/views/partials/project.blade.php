{{-- M51.02 For which project or event. Needs $projects (id => name), $project; $must on wish. Added by hand (batch 31). --}}
@php $chosen = (string) old('operation_id', $project); @endphp
@if ($projects !== [] || ($must ?? false))
    <div><label for="operation_id" class="label">{{ __('club_gifts.fields.operation_id') }}@if ($must ?? false) <span class="text-red-600">*</span>@endif</label><select id="operation_id" name="operation_id" @class(['input', 'input-error' => $errors->has('operation_id')])><option value="">{{ __(($must ?? false) ? 'ui.select_one' : 'club_gifts.no_project') }}</option>@foreach ($projects as $id => $name)<option value="{{ $id }}" @selected($chosen === (string) $id)>{{ $name }}</option>@endforeach</select>
        @if ($projects === [])<p class="help">{{ __('club_gifts.none_projects') }} @if (\Illuminate\Support\Facades\Route::has('panel.club_programs.create'))<a href="{{ route('panel.club_programs.create') }}" class="underline">{{ __('club_gifts.new_project') }}</a>@endif</p>@endif @error('operation_id')<p class="error">{{ $message }}</p>@enderror</div>
@endif
