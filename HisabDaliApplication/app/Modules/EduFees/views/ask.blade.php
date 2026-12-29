{{-- M73.02, M74.02 A single fee (exam, admission, other) for classes or one student. Needs what EduAskController::create gives. Added by hand (batch 43). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display; $k = $school ? 'school' : 'coaching'; $picked = (array) old('groups', []); @endphp
<x-layouts.panel :title="__('edu_fees.ask.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('edu_fees.ask.title') }}@if ($student): {{ $who($student) }}@endif</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('edu_fees.ask.help') }}</p>
    @include('edu_fees::partials.nav')
    @if ($heads === [])<p class="card max-w-2xl text-gray-600">{{ __('edu_fees.ask.no_head') }} <a href="{{ $to('fee_heads.create', ['kind' => 'exam']) }}" class="underline">{{ __('edu_fees.buttons.head') }}</a></p>@else
        <form method="POST" action="{{ $to('fees.ask.store') }}" class="card max-w-2xl space-y-4" novalidate>@csrf <input type="hidden" name="form_key" value="{{ old('form_key', $key) }}">
            @if ($student)<input type="hidden" name="student" value="{{ $student->getKey() }}"><p>{{ $student->plain() }}</p>@endif
            <x-form.select name="head_id" :label="__('edu_fees.fields.head_id')" :options="$heads" required />
            <x-form.text name="title" :label="__('edu_fees.fields.title')" :help="__('edu_fees.ask.title_help')" maxlength="80" />
            @if (! $student)<fieldset><legend class="label">{{ __('edu_fees.fields.groups') }}</legend><div class="grid gap-1 sm:grid-cols-2">@foreach ($groups as $id => $name)<label class="flex items-center gap-2 py-1 text-sm"><input type="checkbox" name="groups[]" value="{{ $id }}" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(in_array((string) $id, $picked, true))> {{ $name }}</label>@endforeach</div>@error('groups')<p class="error">{{ $message }}</p>@enderror</fieldset>@endif
            <div class="grid gap-4 sm:grid-cols-2"><x-form.number name="sum" :label="__('edu_fees.fields.each')" :help="__('edu_fees.ask.sum_help')" /><x-form.date name="due_on" :label="__('edu_fees.fields.due_on')" :value="$today" required /></div>
            <button type="submit" class="btn-primary !px-6 !py-3">{{ __('edu_fees.ask.button') }}</button>
        </form>
    @endif
    @if (! $student && $last->isNotEmpty())<h2 class="mb-1 mt-5 font-semibold">{{ __('edu_fees.ask.last') }}</h2><p class="help mb-1 max-w-2xl">{{ __('edu_fees.ask.back_help') }}</p>
        <ul class="card max-w-2xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($last as $l)<li class="flex items-center gap-3 px-4 py-3"><span class="min-w-0 flex-1">{{ $l->title }}<span class="block text-gray-600">{{ __('edu_fees.ask.of', ['n' => Display::number($l->n), 'sum' => SheetList::sum((int) $l->paisa), 'date' => SheetList::date($l->due_on)]) }}</span></span><form method="POST" action="{{ $to('fees.ask.back') }}">@csrf<input type="hidden" name="key" value="{{ $l->ask_key }}"><button type="submit" class="btn-secondary">{{ __('edu_fees.ask.back') }}</button></form></li>@endforeach</ul>@endif
</x-layouts.panel>
