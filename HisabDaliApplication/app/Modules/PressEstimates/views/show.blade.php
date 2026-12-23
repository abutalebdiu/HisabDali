{{-- M46.02 One estimate: the prices, the quotation made from it, the job orders, and the figures; costs only with $cost. Needs $estimate, $open, $cost, $quotation, $mayQuote, $drafts, $jobs. Added by hand (batch 28). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Quotations\Models\Quotation; use App\Support\Access\Access; use App\Support\Display;
    $spec = $estimate->spec(); $prices = $estimate->prices(); $live = $jobs->where('state', '<>', 'cancelled'); $needsName = $estimate->party_id === null && blank($estimate->customer_name);
    $agreed = $quotation !== null && ($quotation->status === Quotation::ACCEPTED || $quotation->isOrder());
@endphp
<x-layouts.panel :title="$estimate->number()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.press_estimates.index') }}" class="btn-link !px-0">← {{ __('press_estimates.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $estimate->name }}</h1><p class="text-gray-700">{{ $estimate->number() }} · {{ __('press_estimates.kinds.'.$estimate->kind) }} · {{ $estimate->customer() ?? __('press_estimates.no_customer') }}</p><p class="mt-1 text-sm text-gray-600">{{ $spec->line() }}</p></div>
        @allowed('service.press.estimate.create')<div class="flex flex-wrap gap-2">
            @if ($open)<a href="{{ route('panel.press_estimates.edit', $estimate) }}" class="btn-secondary">{{ __('ui.edit') }}</a>@endif
            <a href="{{ route('panel.press_estimates.create', ['like' => $estimate->getKey()]) }}" class="btn-secondary">{{ __('press_estimates.copy') }}</a>
        </div>@endallowed
    </div>

    <section class="card mb-4 max-w-2xl"><h2 class="mb-1 font-semibold">{{ __('press_estimates.figures.price') }}</h2>
        <ul class="divide-y divide-gray-100">@foreach ($prices as $one)<li class="flex justify-between gap-3 py-2"><span>{{ __('press_estimates.pieces', ['n' => Display::number($one['qty'])]) }}</span><span class="font-semibold tabular-nums">{{ Money::show($one['price']) }}</span></li>@endforeach</ul>
    </section>

    <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ __('press_estimates.quote.title') }}</h2>
        @if ($quotation)
            <p class="mt-1">{{ __('press_estimates.quote.made', ['number' => $quotation->number]) }} · {{ __('press_estimates.quote.state', ['state' => __('quotations.options.status.'.$quotation->status)]) }}</p>
            @allowed('core.sales.quotation.view')<p class="mt-2"><a href="{{ route('panel.quotations.show', $quotation) }}" class="btn-secondary">{{ __('press_estimates.quote.open') }}</a></p><p class="help">{{ __('press_estimates.quote.after') }}</p>@endallowed
        @elseif ($open && $mayQuote && Access::allows('service.press.estimate.create'))
            <form method="POST" action="{{ route('panel.press_estimates.quote', $estimate) }}" class="mt-2 space-y-3" novalidate>@csrf
                @if (count($prices) > 1)<fieldset><legend class="label">{{ __('press_estimates.quote.pick') }}</legend>@foreach ($prices as $i => $one)<label class="mr-4 inline-flex items-center gap-2 py-1"><input type="checkbox" name="options[]" value="{{ $i }}" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(in_array((string) $i, (array) old('options', []), true))> {{ __('press_estimates.pieces', ['n' => Display::number($one['qty'])]) }}</label>@endforeach<p class="help">{{ __('press_estimates.quote.pick_help') }}</p></fieldset>
                @else<input type="hidden" name="options[]" value="0">@endif
                @error('options')<p class="error">{{ $message }}</p>@enderror
                @if ($drafts->isNotEmpty())<x-form.select name="into" :label="__('press_estimates.quote.into')" :options="$drafts->mapWithKeys(fn ($d) => [(string) $d->getKey() => $d->number.', '.Money::show($d->total_paisa)])->all()" :help="__('press_estimates.quote.into_help')" />@endif
                @if ($needsName)<div class="grid gap-3 sm:grid-cols-2"><x-form.text name="customer_name" :label="__('press_estimates.fields.customer_name')" maxlength="100" required /><x-form.mobile name="mobile" :label="__('press_estimates.fields.mobile')" /></div>@endif
                <button type="submit" class="btn-primary !py-3">{{ __('press_estimates.quote.make') }}</button>
            </form>
        @else<p class="mt-1 text-sm text-gray-600">{{ __('press_estimates.quote.none') }}</p>@endif
    </section>

    @allowed('service.press.job.view')
    <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ __('press_estimates.job.title') }}</h2>
        @if ($jobs->isNotEmpty())<ul class="divide-y divide-gray-100">@foreach ($jobs as $job)<li class="flex justify-between gap-3 py-2"><a href="{{ route('panel.press_jobs.show', $job) }}" class="text-emerald-800 underline">{{ $job->number() }}, {{ __('press_estimates.pieces', ['n' => Display::number($job->quantity)]) }}</a><span>{{ $job->stateLabel() }}</span></li>@endforeach</ul>@endif
        @if ($quotation && ! $agreed)<p class="mt-1 text-sm text-gray-700">{{ __('press_estimates.quote.wait') }}</p>
        @elseif (Access::allows('service.press.job.create') && ($agreed || $live->isEmpty()))
            <div class="mt-2 flex flex-wrap gap-2">
                @if ($quotation)@include('press_jobs::partials.from_quotation', ['quotation' => $quotation, 'bare' => true])
                @else @foreach ($prices as $i => $one)<a href="{{ route('panel.press_jobs.create', ['estimate' => $estimate->getKey(), 'option' => $i]) }}" class="btn-secondary">{{ __('press_estimates.job.make', ['n' => __('press_estimates.pieces', ['n' => Display::number($one['qty'])])]) }}</a>@endforeach @endif
            </div>
        @endif
    </section>
    @endallowed

    <div class="max-w-4xl space-y-4">@include('press_estimates::partials.figures', ['result' => $estimate->result, 'edit' => false])</div>
    @if ($estimate->notes)<p class="card mt-4 max-w-2xl whitespace-pre-line text-sm">{{ $estimate->notes }}</p>@endif
    <p class="mt-4 text-sm text-gray-600">{{ __('press_estimates.by', ['name' => $estimate->creator?->name ?? '-', 'date' => Display::date($estimate->created_at->timezone('Asia/Dhaka'))]) }} {{ __('press_estimates.rates_note') }}</p>
    @if ($open)@allowed('service.press.estimate.create')<form method="POST" action="{{ route('panel.press_estimates.destroy', $estimate) }}" class="mt-4">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 !text-red-700">{{ __('ui.delete') }}</button></form>@endallowed @endif
</x-layouts.panel>
