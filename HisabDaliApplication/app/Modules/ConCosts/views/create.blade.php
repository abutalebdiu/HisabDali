{{-- M45.02 One form for a cost of a site (/panel/con_costs/create?project=&kind=). Needs $projects, $chosen, $kind, $headings, $accounts, $cash, $parties, $machines, $pers, $today, $key, $latest. Without javascript every part of it is open. Added by hand (batch 28). --}}
@php use App\Modules\ConCosts\Requests\SiteCostRequest; use App\Modules\ConCosts\Support\Costs; $paid = old('paid', 'all'); @endphp
<x-layouts.panel :title="__('con_costs.form.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_costs.index', array_filter(['project' => $chosen])) }}" class="btn-link !px-0">← {{ __('con_costs.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('con_costs.form.title') }}</h1>
    @if ($projects === [])<p class="card text-gray-600">{{ __('con_costs.none') }} @allowed('service.contractor.project.manage')<a href="{{ route('panel.con_projects.index') }}" class="btn-link">{{ __('con_costs.new_project') }}</a>@endallowed</p>
    @else
        <form method="POST" action="{{ route('panel.con_costs.store') }}" class="card max-w-2xl space-y-4" data-site-cost novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
            @error('form')<p class="error">{{ $message }}</p>@enderror
            <x-form.select name="project_id" :label="__('con_costs.fields.project_id')" :options="$projects" :value="$chosen" required />
            <fieldset><legend class="label">{{ __('con_costs.fields.kind') }}</legend>
                <div class="grid grid-cols-2 gap-2">@foreach (Costs::KINDS as $one)<label class="flex min-h-12 items-center gap-2 rounded-lg border border-gray-300 px-3 py-2"><input type="radio" name="kind" value="{{ $one }}" class="h-5 w-5 text-emerald-600" @checked($kind === $one)> {{ __('con_costs.pick.'.$one) }}</label>@endforeach</div>
                @error('kind')<p class="error">{{ $message }}</p>@enderror</fieldset>
            <div data-only="heading"><x-form.select name="account_id" :label="__('con_costs.fields.account_id')" :options="$headings" /></div>
            <p class="help !mt-0" data-only="material">{{ __('con_costs.form.in_stock') }}</p>
            <x-form.text name="what" :label="__('con_costs.fields.what')" maxlength="120" />
            <fieldset data-only="hire" class="space-y-3 rounded-lg bg-gray-50 p-3"><legend class="sr-only">{{ __('con_costs.form.machine') }}</legend>
                <x-form.text name="machine" :label="__('con_costs.fields.machine')" maxlength="120" />
                <div class="grid grid-cols-3 gap-2"><x-form.number name="qty" :label="__('con_costs.fields.qty')" /><x-form.select name="per" :label="__('con_costs.fields.per')" :options="collect($pers)->mapWithKeys(fn ($p) => [$p => __('con_costs.per.'.$p)])->all()" value="day" /><x-form.number name="rate" :label="__('con_costs.fields.rate')" /></div>
                @if ($machines !== [])<x-form.select name="asset_id" :label="__('con_costs.fields.asset_id')" :options="$machines" />@endif
                <p class="help !mt-0">{{ __('con_costs.form.machine_help') }}</p></fieldset>
            <x-form.number name="amount" :label="__('con_costs.fields.amount')" class="text-lg" />
            <fieldset><legend class="label">{{ __('con_costs.fields.paid') }}</legend>
                <div class="grid gap-2 sm:grid-cols-3">@foreach (SiteCostRequest::PAID as $one)<label class="flex min-h-12 items-center gap-2 rounded-lg border border-gray-300 px-3 py-2"><input type="radio" name="paid" value="{{ $one }}" class="h-5 w-5 text-emerald-600" @checked($paid === $one)> {{ __('con_costs.paid.'.$one) }}</label>@endforeach</div>
                @error('paid')<p class="error">{{ $message }}</p>@enderror</fieldset>
            <div data-paid="part"><x-form.number name="paid_now" :label="__('con_costs.fields.paid_now')" /></div>
            <div data-paid="all part"><x-form.select name="payment_account_id" :label="__('con_costs.fields.payment_account_id')" :options="$accounts" :value="$cash" /></div>
            <fieldset class="grid gap-3 sm:grid-cols-2"><legend class="label">{{ __('con_costs.form.who') }}</legend><x-form.select name="party_id" :options="$parties" :aria-label="__('con_costs.fields.party_id')" /><x-form.text name="party_name" maxlength="100" :placeholder="__('con_costs.fields.party_name')" :aria-label="__('con_costs.fields.party_name')" /><p class="help !mt-0 sm:col-span-2">{{ __('con_costs.form.who_help') }}</p></fieldset>
            <x-form.date name="day" :label="__('con_costs.fields.day')" :value="$today" :max="$today" required />
            <details @if (filled(old('note')) || filled(old('receipt_no')) || $errors->hasAny(['note', 'receipt_no'])) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('con_costs.form.more') }}</summary><div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.text name="receipt_no" :label="__('con_costs.fields.receipt_no')" maxlength="40" /><x-form.text name="note" :label="__('con_costs.fields.note')" maxlength="200" /></div></details>
            <button type="submit" class="btn-primary w-full justify-center !py-3 text-base sm:w-auto">{{ __('con_costs.form.save') }}</button>
        </form>
        @if (Route::has('panel.con_labour.index'))@allowed('service.contractor.labour.view')<p class="mt-3 text-sm text-gray-600">{{ __('con_costs.form.wages') }}: <a href="{{ route('panel.con_labour.index') }}" class="underline">{{ __('con_costs.form.wages_link') }}</a></p>@endallowed @endif
        @if ($latest->isNotEmpty())<section class="card mt-4 max-w-2xl" aria-labelledby="latest-title"><h2 id="latest-title" class="font-semibold">{{ __('con_costs.form.latest') }}</h2>@include('con_costs::partials.lines', ['lines' => $latest])</section>@endif
        <script>
            (() => { const form = document.querySelector('[data-site-cost]'); if (! form) return;
                const of = (name) => form.querySelector('input[name="' + name + '"]:checked')?.value; const num = (name) => parseFloat(form.elements[name].value.replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0;
                const fit = () => { form.querySelectorAll('[data-only]').forEach((b) => { b.hidden = b.dataset.only !== of('kind'); }); form.querySelectorAll('[data-paid]').forEach((b) => { b.hidden = ! b.dataset.paid.split(' ').includes(of('paid')); }); };
                const sum = () => { const all = num('qty') * num('rate'); form.elements.amount.placeholder = of('kind') === 'hire' && all > 0 ? all.toLocaleString('{{ app()->getLocale() === 'en' ? 'en-IN' : 'bn-BD' }}') : ''; };
                form.addEventListener('change', () => { fit(); sum(); }); form.addEventListener('input', sum); fit(); sum(); })();
        </script>
    @endif
</x-layouts.panel>
