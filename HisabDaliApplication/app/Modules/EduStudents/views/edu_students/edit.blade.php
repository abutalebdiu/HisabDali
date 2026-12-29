{{-- M73.01, M74.02 Name, relation, first day and rolls put right. Needs $student. Added by hand (batch 43). --}}
@php use App\Modules\EduStudents\Models\EduStudent; use App\Support\TickBox; $rolls = is_array(old('rolls')) ? old('rolls') : []; $first = $student->current->first(); @endphp
<x-layouts.panel :title="__('ui.edit_item', ['item' => $w('edu_students.singular')])">
    @include('edu_students::partials.head', ['title' => __('ui.edit_item', ['item' => $w('edu_students.singular')])])
    <form method="POST" action="{{ $to('update', $student) }}" class="card max-w-2xl space-y-4" novalidate autocomplete="off">@csrf @method('PUT')
        <x-form.text name="name" :label="$w('edu_students.fields.name')" :value="$student->name" required maxlength="100" autocomplete="off" />
        <x-form.select name="relation" :label="$w('edu_students.fields.relation')" :value="$student->relation" :options="array_intersect_key($w('edu_students.relations'), array_flip($school ? array_diff(EduStudent::RELATIONS, ['self']) : EduStudent::RELATIONS))" required />
        @unless ($school)<label class="flex items-start gap-2">{{ TickBox::mark('adult') }}<input type="checkbox" name="adult" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(TickBox::on('adult', $student->relation === 'self'))> <span>{{ $w('edu_students.fields.adult') }}</span></label>@error('adult')<p class="error" role="alert">{{ $message }}</p>@enderror @endunless
        <x-form.date name="on" :label="$w('edu_students.fields.on')" :value="$student->admitted_on->toDateString()" required />
        @foreach ($house === 'tutor' ? [] : $student->current as $e)@php $id = (string) $e->group_id; $typed = $rolls[$id] ?? $e->roll; @endphp<div><label for="roll_{{ $loop->index }}" class="label">{{ $e->group->label() }}: {{ $w('edu_students.fields.roll') }}</label><input type="text" inputmode="numeric" id="roll_{{ $loop->index }}" name="rolls[{{ $id }}]" value="{{ is_scalar($typed) ? $typed : '' }}" class="input max-w-40"></div>@endforeach
        @error('roll')<p class="error" role="alert">{{ $message }}</p>@enderror @error('rolls.*')<p class="error" role="alert">{{ $message }}</p>@enderror
        @if ($school && $first !== null)<x-form.number name="year" :label="$w('edu_students.fields.year')" :value="$first->year" :decimals="0" />@endif
        <p class="help">{{ $w('edu_students.help.edit') }}</p>
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ $to('show', $student) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
