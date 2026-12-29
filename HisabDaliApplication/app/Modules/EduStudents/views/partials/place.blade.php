{{-- M73.01, M74.02 Into which class (one, with year and roll) or which batches (several, each with a roll). Needs $school, $groups, $sizes; $group (chosen beforehand), $year. Added by hand (batch 43). --}}
@php
    use App\Modules\EduStudents\Support\EduSettings; use App\Support\TickBox;
    $words = fn ($g) => $g->label().($g->seats === null ? '' : ' · '.(($free = $g->seats - ($sizes[(string) $g->getKey()] ?? 0)) > 0 ? __('edu_students.seats_left', ['n' => EduSettings::num($free)]) : __('edu_students.seats_none')));
    $picked = TickBox::picked('groups', isset($group) ? [(string) $group->getKey()] : []); $rolls = is_array(old('rolls')) ? old('rolls') : [];
@endphp
@if ($groups->isEmpty())<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('edu_students.no_group.'.$house) }} <a href="{{ $school ? route('panel.school_classes.index') : (Route::has('panel.coaching_batches.index') ? route('panel.coaching_batches.index') : $to('index')) }}" class="btn-link !px-0">{{ __('edu_students.no_group_go.'.$house) }}</a></p>
@elseif ($school)
    <x-form.select name="group" :label="__('edu_students.fields.group')" :value="isset($group) ? $group->getKey() : null" :options="$groups->mapWithKeys(fn ($g) => [(string) $g->getKey() => $words($g)])" required />
    <div class="grid grid-cols-2 gap-3"><x-form.number name="roll" :label="__('edu_students.fields.roll')" :decimals="0" /><x-form.number name="year" :label="__('edu_students.fields.year')" :value="$year ?? substr($today, 0, 4)" :decimals="0" /></div>
    @error('groups')<p class="error" role="alert">{{ $message }}</p>@enderror
@else
    <fieldset><legend class="label">{{ __('edu_students.fields.groups') }} <span class="text-red-600">*</span></legend>{{ TickBox::mark('groups') }}
        <ul class="divide-y divide-gray-100 rounded-lg border border-gray-200">@foreach ($groups as $g)@php $id = (string) $g->getKey(); @endphp<li class="flex items-center justify-between gap-3 px-3 py-2"><label class="flex min-w-0 items-center gap-2"><input type="checkbox" name="groups[]" value="{{ $id }}" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(in_array($id, $picked, true))> <span>{{ $words($g) }}</span></label><input type="text" inputmode="numeric" name="rolls[{{ $id }}]" value="{{ is_scalar($rolls[$id] ?? null) ? $rolls[$id] : '' }}" class="input w-20 shrink-0" placeholder="{{ __('edu_students.fields.roll') }}" aria-label="{{ $g->label().' '.__('edu_students.fields.roll') }}"></li>@endforeach</ul>
        @error('groups')<p class="error" role="alert">{{ $message }}</p>@enderror @error('roll')<p class="error" role="alert">{{ $message }}</p>@enderror @error('group')<p class="error" role="alert">{{ $message }}</p>@enderror</fieldset>
@endif
@include('edu_students::partials.over')
