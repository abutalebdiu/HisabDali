{{-- M45.05 A running bill is written or changed. Needs what ConBillController::form() gives. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $contract = (int) $project->contract_paisa; $title = $bill ? __('con_bills.form.edit', ['bill' => $bill->label()]) : __('con_bills.new'); $plain = fn (?int $p) => $p === null ? null : rtrim(rtrim(number_format($p / 100, 2, '.', ''), '0'), '.'); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $bill ? route('panel.con_bills.show', $bill) : route('panel.con_bills.project', $project) }}" class="btn-link !px-0">← {{ $bill ? $bill->label() : $project->name }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <p class="mb-4 text-gray-700">{{ $project->label() }}</p>
    @if ($no === null)<p class="card text-gray-600">{{ __('con_bills.errors.after_final') }}</p>
    @else
    <form method="POST" action="{{ $bill ? route('panel.con_bills.update', $bill) : route('panel.con_bills.store') }}" class="max-w-3xl space-y-4" novalidate>@csrf @if ($bill) @method('PUT') @endif
        <input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="project_id" value="{{ $project->getKey() }}">
        @foreach (['form', 'form_key', 'lines'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <section class="card space-y-3">
            <p class="text-sm text-gray-700">{{ $before > 0 ? __('con_bills.form.before', ['amount' => Money::show($before)]) : __('con_bills.form.first') }} {{ $contract > 0 ? __('con_bills.form.contract', ['amount' => Money::show($contract), 'left' => Money::signed($contract - $before)]) : __('con_bills.form.no_contract') }}</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-form.number name="upto" :label="__('con_bills.fields.upto')" :value="$bill?->basis === 'upto' ? $plain($bill->claim_paisa) : null" />
                <x-form.number name="this" :label="__('con_bills.fields.this')" :value="$bill?->basis === 'this' && $rows === [] ? $plain($bill->claim_paisa) : null" />
                <x-form.date name="billed_on" :label="__('con_bills.fields.billed_on')" :value="$bill?->billed_on->toDateString() ?? $today" :max="$today" required />
            </div>
            <x-form.checkbox name="is_final" :label="__('con_bills.fields.is_final')" :checked="(bool) $bill?->is_final" :help="__('con_bills.form.final_help')" />
            @error('is_final')<p class="error">{{ $message }}</p>@enderror
        </section>
        @if ($errors->has('over_ok') || old('over_ok'))
            <div class="card border-amber-300 bg-amber-50"><label class="flex items-start gap-2"><input type="checkbox" name="over_ok" value="1" class="mt-1 size-4" @checked(old('over_ok'))>{{ __('con_bills.form.over_ok') }}</label>@error('over_ok')<p class="error">{{ $message }}</p>@enderror</div>
        @endif
        <details class="card" @if ($rows !== [] || old('lines') || $errors->hasAny(['lines', 'lines.*'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('con_bills.fields.lines') }}</summary>
            <p class="help">{{ __('con_bills.form.lines_help') }}</p>
            @for ($i = 0; $i < $count; $i++)
                <div class="mt-3 grid grid-cols-6 gap-2 border-t border-gray-100 pt-3">
                    <div class="col-span-6 sm:col-span-6"><x-form.text :name="'lines['.$i.'][what]'" :label="Display::number($i + 1).'. '.__('con_bills.fields.what')" :value="$rows[$i]['what'] ?? null" maxlength="200" /></div>
                    <div class="col-span-2"><x-form.number :name="'lines['.$i.'][quantity]'" :decimals="3" :label="__('con_bills.fields.quantity')" :value="$rows[$i]['quantity'] ?? null" /></div>
                    <div class="col-span-2"><x-form.text :name="'lines['.$i.'][unit]'" :label="__('con_bills.fields.unit')" :value="$rows[$i]['unit'] ?? null" maxlength="30" /></div>
                    <div class="col-span-2"><x-form.number :name="'lines['.$i.'][rate]'" :label="__('con_bills.fields.rate')" :value="$rows[$i]['rate'] ?? null" /></div>
                </div>
            @endfor
            @if ($count < $max)<p class="mt-3"><button type="submit" formaction="{{ route('panel.con_bills.more') }}" class="btn-secondary">+ {{ __('con_bills.form.more') }}</button></p>@endif
        </details>
        <details class="card" @if ($bill?->from_day || $bill?->to_day || $bill?->client_ref || $bill?->note || $errors->hasAny(['from_day', 'to_day', 'client_ref', 'note'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('con_bills.form.extra') }}</summary>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <x-form.date name="from_day" :label="__('con_bills.fields.from_day')" :value="$bill?->from_day?->toDateString()" /><x-form.date name="to_day" :label="__('con_bills.fields.to_day')" :value="$bill?->to_day?->toDateString()" />
                <x-form.text name="client_ref" :label="__('con_bills.fields.client_ref')" :value="$bill?->client_ref" maxlength="80" /><x-form.text name="note" :label="__('con_bills.fields.note')" :value="$bill?->note" maxlength="300" />
            </div>
        </details>
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ $bill ? __('ui.save') : __('con_bills.form.save') }}</button>
    </form>
    @endif
</x-layouts.panel>
