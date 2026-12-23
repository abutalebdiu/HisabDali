{{-- M47.02 Money of a client came (/panel/free_invoices/receipts/create?client=…&currency=…). Needs what FreeReceiptController::create() gives. Works without javascript; with it only the boxes that count for the chosen place are shown. Added by hand (batch 29). --}}
@php
    use App\Modules\FreeProjects\Support\Fx; use App\Support\Access\Access; use App\Support\Display;
    $foreign = $currency !== Fx::TAKA; $id = (string) $client->getKey(); $v = ['currency' => $currency]; $all = (int) $open->sum('due_minor'); $one = count($picked) === 1 ? $open->first(fn ($i) => (string) $i->getKey() === (string) $picked[0]) : null;
    $usual = collect($wallets)->filter(fn ($w) => $w->usual_fee_bp !== null)->map(fn ($w) => (int) $w->usual_fee_bp);
@endphp
<x-layouts.panel :title="__('free_invoices.take_money')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_invoices.receipts.index') }}" class="btn-link !px-0">← {{ __('free_receipts.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('free_receipts.form.from', ['client' => $client->name]) }}</h1>
    <nav class="my-3 flex flex-wrap items-center gap-2 text-sm" aria-label="{{ __('free_receipts.fields.currency') }}">@foreach (array_keys(Fx::currencies()) as $code)<a href="{{ route('panel.free_invoices.receipts.create', array_filter(['client' => $id, 'project' => $project?->getKey(), 'currency' => $code])) }}" @if ($code === $currency) aria-current="true" @endif @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $code === $currency, 'border-gray-200 bg-white text-gray-700' => $code !== $currency])>{{ $code }}</a>@endforeach</nav>
    <form method="POST" action="{{ route('panel.free_invoices.receipts.store') }}" class="max-w-3xl space-y-4" novalidate id="free-money" data-usual="{{ $usual->toJson() }}">@csrf
        <input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="party_id" value="{{ $id }}"><input type="hidden" name="currency" value="{{ $currency }}">
        @foreach (['form', 'form_key', 'party_id', 'currency'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <section class="card"><h2 class="font-semibold">{{ __('free_receipts.fields.invoice_ids') }}</h2>
            @if ($open->isEmpty())<p class="mt-1 text-sm text-gray-700">{{ __('free_receipts.form.none_due') }}</p>
            @else<p class="help">{{ __('free_receipts.form.oldest') }}</p>
                <ul class="mt-2 divide-y divide-gray-100">@foreach ($open as $invoice)<li><label class="flex items-start gap-3 py-2 text-sm"><input type="checkbox" name="invoice_ids[]" value="{{ $invoice->getKey() }}" class="mt-0.5 size-5" @checked(in_array((string) $invoice->getKey(), $picked, true))><span class="min-w-0 flex-1">{{ Display::digits((string) $invoice->number()) }}@if ($invoice->project), {{ $invoice->project->name }}@endif<span class="block text-xs text-gray-600">{{ Display::date($invoice->issued_on) }}</span></span><span class="shrink-0 tabular-nums">{{ Fx::show($invoice->due_minor, $currency) }}</span></label></li>@endforeach</ul>@endif
            @error('invoice_ids')<p class="error">{{ $message }}</p>@enderror
            <label class="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" name="advance" value="1" class="size-5" @checked(old('advance', $open->isEmpty()))>{{ __('free_receipts.fields.advance') }}</label>
            @if ($errors->has('rest_ahead') || old('rest_ahead'))<div class="mt-2 rounded-lg border border-amber-300 bg-amber-50 p-3">@error('rest_ahead')<p class="mb-1 text-sm text-amber-900" role="alert">{{ $message }}</p>@enderror<label class="flex items-start gap-2 text-sm"><input type="checkbox" name="rest_ahead" value="1" class="mt-0.5 size-5" @checked(old('rest_ahead'))>{{ __('free_receipts.form.rest_ahead') }}</label></div>@endif
            @if ($projects !== [])<div class="mt-2 max-w-md"><x-form.select name="project_id" :label="__('free_receipts.fields.project_id')" :options="$projects" :value="$project?->getKey()" /></div>@endif
        </section>
        <section class="card grid gap-3 sm:grid-cols-2">
            @include('free_invoices::receipts.to', ['label' => __('free_receipts.fields.to')])
            <x-form.date name="day" :label="__('free_receipts.fields.day')" :value="$today" :max="$today" required />
            @if ($foreign)
                <x-form.number name="minor" :label="__('free_receipts.fields.minor', $v)" :value="$one ? Fx::plain($one->due_minor) : null" :help="__('free_receipts.form.minor_help')" required />
                <div data-for="w"><x-form.number name="rate" :decimals="4" :label="__('free_receipts.fields.rate', $v)" :value="$rate['rate'] ?? null" :help="__('free_receipts.form.wallet_help').($rate ? ' '.__('free_receipts.form.rate_last', ['rate' => Display::digits($rate['rate']), 'day' => $rate['day']]) : '')" /></div>
                <div data-for="a"><x-form.number name="got" :label="__('free_receipts.fields.got')" :help="__('free_receipts.form.account_help')" /></div>
            @else
                <x-form.number name="got" :label="__('free_receipts.fields.got')" :value="$one ? Fx::plain($one->due_minor) : null" :help="__('free_receipts.form.taka_help')" required />
            @endif
        </section>
        <section class="card grid gap-3 sm:grid-cols-2">
            <div><x-form.number name="fee" :label="__('free_receipts.fields.fee', $v)" :help="__('free_receipts.form.fee_help')" /><p class="help" id="usual-fee" data-words="{{ __('free_receipts.form.usual_fee', ['percent' => '%p', 'amount' => '%a']) }}" hidden></p></div>
            <x-form.number name="transfer" :label="__('free_receipts.fields.transfer', $v)" />
            <div data-for="a"><x-form.number name="tax" :label="__('free_receipts.fields.tax')" :help="__('free_receipts.form.tax_help')" /></div>
            <x-form.text name="note" :label="__('free_receipts.fields.note')" maxlength="150" />
        </section>
        @if ($foreign)
        <details class="card" data-for="a" @if ($errors->hasAny(['certificate_no', 'certificate_on']) || old('certificate_no')) open @endif><summary class="cursor-pointer font-semibold">{{ __('free_receipts.form.paper') }}</summary><p class="help">{{ __('free_receipts.form.paper_help') }}</p>
            <div class="mt-3 grid gap-3 sm:grid-cols-2"><x-form.text name="certificate_no" :label="__('free_receipts.fields.certificate_no')" maxlength="80" /><x-form.date name="certificate_on" :label="__('free_receipts.fields.certificate_on')" :max="$today" /></div>
            <label class="mt-3 flex items-center gap-2 text-sm"><input type="checkbox" name="certificate_got" value="1" class="size-5" @checked(old('certificate_got'))>{{ __('free_receipts.fields.certificate_got') }}</label></details>
        @if ($wallets === [] && Access::allows('service.freelance.wallet.view'))<p class="text-sm text-gray-600">{{ __('free_receipts.form.no_wallet') }} <a href="{{ route('panel.free_wallets.index') }}" class="underline">{{ __('free_receipts.form.to_wallets') }}</a></p>@endif
        @endif
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('free_receipts.form.save') }}</button>
    </form>
    <script>
        (() => { const f = document.getElementById('free-money'), to = f.elements.to, usual = JSON.parse(f.dataset.usual || '{}'), hint = document.getElementById('usual-fee'), minor = f.elements.minor, bn = document.documentElement.lang !== 'en';
            const read = v => parseFloat(v.replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[^0-9.]/g, '')) || 0, say = n => n.toLocaleString(bn ? 'bn-BD' : 'en-US', { maximumFractionDigits: 2 });
            const draw = () => { const [kind, id] = to.value.split(':'); f.querySelectorAll('[data-for]').forEach(b => { b.hidden = kind !== '' && kind !== b.dataset.for; });
                const bp = kind === 'w' ? usual[id] : undefined, sum = minor ? read(minor.value) : 0; hint.hidden = bp === undefined || sum === 0; if (! hint.hidden) hint.textContent = hint.dataset.words.replace('%p', say(bp / 100)).replace('%a', say(Math.round(sum * bp / 100) / 100)); };
            [to, minor].filter(Boolean).forEach(b => { b.addEventListener('input', draw); b.addEventListener('change', draw); }); draw(); })();
    </script>
</x-layouts.panel>
