{{-- M73.01, M74.02 Here again: the leaving was a mistake, or he comes anew. Needs $student, $groups, $sizes, $refused (the consent was taken back), $today. Added by hand (batch 43). --}}
@php $how = old('how') === 'anew' ? 'anew' : 'mistake'; @endphp
<x-layouts.panel :title="__('edu_students.steps.back')">
    @include('edu_students::partials.head', ['title' => __('edu_students.steps.back')])
    <form method="POST" action="{{ $to('back.save', $student) }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        @foreach (['mistake', 'anew'] as $key)<label class="flex items-start gap-2"><input type="radio" name="how" value="{{ $key }}" class="mt-0.5 h-5 w-5 border-gray-300 text-emerald-600" @checked($how === $key)> <span>{{ __('edu_students.back.'.$key) }}</span></label>@endforeach
        <fieldset class="space-y-4 rounded-lg border border-gray-200 p-3"><legend class="px-1 text-sm text-gray-700">{{ __('edu_students.back.only_anew') }}</legend>
            @include('edu_students::partials.place')
            <x-form.date name="on" :label="__('edu_students.fields.on')" :value="$today" /></fieldset>
        @if ($refused)@include('edu_students::partials.consent', ['paper' => $to('consent', ['student' => $student->getKey()])])@endif
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ $to('show', $student) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
