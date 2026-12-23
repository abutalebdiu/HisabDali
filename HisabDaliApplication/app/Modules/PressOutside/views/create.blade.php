{{-- M46.05 Work is given to a supplier (/panel/press_outside/create?job=…). One supplier, a row for each job; the first row stands open. Needs $job, $jobs, $kinds, $suppliers, $others, $today, $key, $rows, $money. Added by hand (batch 29). --}}
@php
    use App\Modules\PressOutside\Models\PressOutsideRow;
    $said = fn (int $i) => collect(['job_id', 'kind', 'what', 'sent', 'price'])->contains(fn ($k) => filled(old("rows.$i.$k"))) || $errors->has("rows.$i.*"); $moreOpen = collect(range(1, max(1, $rows - 1)))->contains($said); $new = filled(old('supplier_name')) || $errors->has('supplier_name') || $errors->has('supplier_mobile') || $suppliers + $others === [];
@endphp
<x-layouts.panel :title="__('press_outside.give')">
    <p class="mb-2 text-sm"><a href="{{ $job ? route('panel.press_jobs.show', $job) : route('panel.press_outside.index') }}" class="btn-link !px-0">← {{ $job ? $job->number() : __('press_outside.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('press_outside.give') }}</h1>
    <form method="POST" action="{{ route('panel.press_outside.store') }}" class="card max-w-2xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        @foreach (['form', 'rows'] as $field)@error($field)<p class="error">{{ $message }}</p>@enderror @endforeach
        @if ($suppliers + $others !== [])
            <div><label for="party_id" class="label">{{ __('press_outside.fields.party_id') }}</label><select id="party_id" name="party_id" @class(['input', 'input-error' => $errors->has('party_id')])><option value="">{{ __('ui.select_one') }}</option>
                @foreach ($suppliers as $id => $name)<option value="{{ $id }}" @selected(old('party_id') === (string) $id)>{{ $name }}</option>@endforeach
                @if ($others !== [])<optgroup label="{{ __('press_outside.others') }}">@foreach ($others as $id => $name)<option value="{{ $id }}" @selected(old('party_id') === (string) $id)>{{ $name }}</option>@endforeach</optgroup>@endif</select>@error('party_id')<p class="error">{{ $message }}</p>@enderror</div>
        @endif
        <details @if ($new) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">+ {{ __('press_outside.new_supplier') }}</summary><div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.text name="supplier_name" :label="__('press_outside.fields.supplier_name')" maxlength="100" /><x-form.mobile name="supplier_mobile" :label="__('press_outside.fields.supplier_mobile')" /></div></details>
        @for ($i = 0; $i < $rows; $i++)
            @if ($i === 1)<details @if ($moreOpen) open @endif><summary class="cursor-pointer font-medium text-emerald-700">+ {{ __('press_outside.form.more') }}</summary>@endif
            <fieldset class="space-y-3 border-t border-gray-100 pt-3"><legend class="sr-only">{{ __('press_outside.form.row', ['n' => \App\Support\Display::number($i + 1)]) }}</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-form.select :name="'rows['.$i.'][job_id]'" :label="__('press_outside.fields.job_id')" :options="$jobs" :value="$i === 0 ? $job?->getKey() : null" />
                    <x-form.select :name="'rows['.$i.'][kind]'" :label="__('press_outside.fields.kind')" :options="$kinds" />
                    <x-form.text :name="'rows['.$i.'][what]'" :label="__('press_outside.fields.what')" maxlength="120" :help="$i === 0 ? __('press_outside.form.what_help') : null" />
                    <x-form.number :name="'rows['.$i.'][sent]'" :decimals="0" :label="__('press_outside.fields.sent')" :value="$i === 0 ? $job?->quantity : null" />
                    @if ($money)<x-form.number :name="'rows['.$i.'][price]'" :label="__('press_outside.fields.price')" /><x-form.select :name="'rows['.$i.'][basis]'" :label="__('press_outside.fields.basis')" :options="collect(PressOutsideRow::BASES)->mapWithKeys(fn ($b) => [$b => __('press_outside.bases.'.$b)])->all()" value="each" />@endif
                </div></fieldset>
        @endfor
        @if ($rows > 1)</details>@endif
        <div class="grid gap-3 sm:grid-cols-2"><x-form.date name="day" :label="__('press_outside.fields.day')" :value="$today" :max="$today" required /><x-form.date name="due_on" :label="__('press_outside.fields.due_on')" /></div>
        <x-form.text name="note" :label="__('press_outside.fields.note')" maxlength="300" :help="__('press_outside.form.note_help')" />
        <button type="submit" class="btn-primary w-full justify-center !py-3 text-base sm:w-auto">{{ __('press_outside.form.save') }}</button>
    </form>
</x-layouts.panel>
