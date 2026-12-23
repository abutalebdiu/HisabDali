{{-- M47.02 A draft is written or changed. Needs what FreeInvoiceController::form() gives. Added by hand (batch 29). --}}
@php
    use App\Modules\FreeProjects\Support\Fx; use App\Support\Display; use Illuminate\Support\Facades\Route;
    $title = $invoice ? __('free_invoices.form.edit') : __('free_invoices.new'); $extra = ['discount', 'due_on', 'language', 'show_taka', 'note', 'currency'];
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $invoice ? route('panel.free_invoices.show', $invoice) : route('panel.free_invoices.index') }}" class="btn-link !px-0">← {{ $invoice ? $invoice->label() : __('free_invoices.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <p class="mb-3 text-gray-700">{{ $client->name }}</p>
    @if ($ready)<p class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">{{ __('free_invoices.form.ready') }} <a href="{{ route('panel.free_projects.bill', $project) }}" class="font-medium underline">{{ __('free_invoices.form.to_bill') }}</a></p>@endif
    <form method="POST" action="{{ $invoice ? route('panel.free_invoices.update', $invoice) : route('panel.free_invoices.store') }}" class="max-w-3xl space-y-4" novalidate>@csrf @if ($invoice) @method('PUT') @endif
        <input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="party_id" value="{{ $client->getKey() }}">
        @foreach (['form', 'form_key', 'party_id'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <section class="card grid gap-3 sm:grid-cols-2">
            <div><label for="project_id" class="label">{{ __('free_invoices.fields.project_id') }}</label><select id="project_id" name="project_id" class="input"><option value="">{{ __('free_invoices.no_project') }}</option>@foreach ($projects as $id => $name)<option value="{{ $id }}" @selected((string) old('project_id', $project?->getKey()) === (string) $id)>{{ $name }}</option>@endforeach</select>@error('project_id')<p class="error">{{ $message }}</p>@enderror</div>
            <div><label for="currency" class="label">{{ __('free_invoices.fields.currency') }}</label><select id="currency" name="currency" class="input">@foreach (Fx::options() as $code => $name)<option value="{{ $code }}" @selected(old('currency', $currency) === $code)>{{ $name }}</option>@endforeach</select>@error('currency')<p class="error">{{ $message }}</p>@enderror</div>
        </section>
        <section class="card"><h2 class="font-semibold">{{ __('free_invoices.fields.lines') }}</h2>
            <p class="help">{{ __('free_invoices.form.lines_help') }} @if ($language === 'en'){{ __('free_invoices.form.lines_foreign') }}@endif</p>
            @error('lines')<p class="error" role="alert">{{ $message }}</p>@enderror
            @for ($i = 0; $i < $count; $i++)
                @php $keepId = (string) ($rows[$i]['keep'] ?? ''); @endphp
                <div class="mt-3 grid grid-cols-6 gap-2 border-t border-gray-100 pt-3">
                    @if (isset($sources[$keepId]))<input type="hidden" name="lines[{{ $i }}][keep]" value="{{ $keepId }}">@endif
                    <div class="col-span-6"><x-form.text :name="'lines['.$i.'][words]'" :label="__('free_invoices.form.line', ['n' => Display::number($i + 1)])" :value="$rows[$i]['words'] ?? null" maxlength="300" />@if (isset($sources[$keepId]))<p class="help">{{ __('free_invoices.form.line_from') }}</p>@endif</div>
                    <div class="col-span-2"><x-form.number :name="'lines['.$i.'][qty]'" :label="__('free_invoices.fields.qty')" :value="$rows[$i]['qty'] ?? '1'" /></div>
                    <div class="col-span-4"><x-form.number :name="'lines['.$i.'][price]'" :label="__('free_invoices.fields.price')" :value="$rows[$i]['price'] ?? null" /></div>
                </div>
            @endfor
            @if ($count < 60)<p class="mt-3"><button type="submit" formaction="{{ route('panel.free_invoices.more') }}" class="btn-secondary">+ {{ __('free_invoices.form.more') }}</button></p>@endif
        </section>
        <details class="card" @if ($invoice?->discount_minor || $invoice?->note || $errors->hasAny($extra)) open @endif><summary class="cursor-pointer font-semibold">{{ __('free_invoices.form.extra') }}</summary>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <x-form.number name="discount" :label="__('free_invoices.fields.discount')" :value="$invoice?->discount_minor ? Fx::plain($invoice->discount_minor) : null" :help="__('free_invoices.form.discount_help', ['currency' => $currency])" />
                <x-form.date name="due_on" :label="__('free_invoices.fields.due_on')" :value="$invoice?->due_on?->toDateString()" :help="__('free_invoices.form.due_help', ['n' => Display::number($days)])" />
                <div><label for="language" class="label">{{ __('free_invoices.fields.language') }}</label><select id="language" name="language" class="input">@foreach (['en', 'bn'] as $l)<option value="{{ $l }}" @selected(old('language', $language) === $l)>{{ __('free_invoices.languages.'.$l) }}</option>@endforeach</select></div>
                <x-form.checkbox name="show_taka" :label="__('free_invoices.fields.show_taka')" :checked="(bool) $invoice?->show_taka" :help="__('free_invoices.form.show_taka_help')" />
                <x-form.textarea name="note" :label="__('free_invoices.fields.note')" :value="$invoice?->note" maxlength="1000" />
            </div>
        </details>
        <div><button type="submit" class="btn-primary w-full sm:w-auto">{{ __('free_invoices.form.save') }}</button><p class="help">{{ __('free_invoices.form.save_help') }}</p></div>
    </form>
</x-layouts.panel>
