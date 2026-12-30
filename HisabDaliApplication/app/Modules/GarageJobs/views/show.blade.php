{{-- M84.02 One job card: where it is and the next press, problems, work and parts with the estimate, the yes, handing back. Needs what GarageJobController::show gives. The money stands in garage_bills::partials.job, who works in garage_mechanics::partials.hands. Added by hand (batch 47). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Support\Access\Access; use App\Support\Display;
    $record = Access::allows('service.garage.job.record'); $manage = Access::allows('service.garage.job.manage'); $billing = Access::allows('service.garage.bill.record'); $f = fn (string $k) => __('garage_jobs.fields.'.$k); $s = fn (string $k, array $v = []) => __('garage_jobs.show.'.$k, $v);
    $open = $job->isOpen(); $working = $job->working(); $early = in_array($job->step, ['taken', 'looking', 'waiting_yes'], true); $last = $job->consents->last(); $today = now('Asia/Dhaka')->toDateString();
    $about = $job->problems->mapWithKeys(fn ($p) => [(string) $p->getKey() => \Illuminate\Support\Str::limit($p->words, 50)])->all(); $row = 'flex justify-between gap-3'; $typed = is_string(old('kind')) ? old('kind') : null;
    $bad = $errors->hasAny(['name', 'work_id', 'item_id', 'qty', 'price', 'line', 'kind']);
@endphp
<x-layouts.panel :title="__('garage_jobs.one', ['n' => $job->number()])">
    <a href="{{ route('panel.garage_jobs.index') }}" class="btn-link !px-0">← {{ __('garage_jobs.title') }}</a>
    <div class="mb-4 flex max-w-3xl flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $job->number() }} · {{ $job->vehicle?->label() }}</h1><p class="text-gray-700">{{ $job->vehicle?->about() }} · {{ $job->name() }}</p>
            @if ($open)<p @class(['font-medium text-rose-700' => $job->isLate(), 'text-gray-600' => ! $job->isLate()])>{{ $job->promised_on ? __('garage_jobs.promised', ['day' => Display::date($job->promised_on)]) : __('garage_jobs.no_promise') }} · {{ __('garage_jobs.days', ['n' => Display::number($job->days())]) }}</p>@endif
            <p class="text-sm text-gray-600">{{ $job->code() }}</p></div>
        @include('garage_jobs::partials.state')
    </div>
    <div class="max-w-3xl space-y-4">
        @error('form')<p class="error">{{ $message }}</p>@enderror
        @if ($job->cancel_reason)<p class="card text-sm">{{ $s('why', ['reason' => $job->cancel_reason]) }}</p>@endif
        @if ($job->refused())<p class="card text-sm">{{ __('garage_jobs.refused') }}@if ($job->out_reason). {{ $s('why', ['reason' => $job->out_reason]) }}@endif</p>@endif
        @if ($open && $record)<section class="card">@include('garage_jobs::partials.next', ['office' => true])</section>@endif

        <div class="flex flex-wrap gap-2">
            @if (filled($job->party?->mobile) && $record)<a href="tel:{{ $job->party->mobile }}" class="btn-secondary">{{ $s('call') }}</a>@endif
            <a href="{{ route('panel.garage_jobs.slip', $job) }}" class="btn-secondary">{{ $s('print_slip') }}</a>
            @if ($lines->isNotEmpty())<a href="{{ route('panel.garage_jobs.estimate', $job) }}" class="btn-secondary">{{ $s('print_estimate') }}</a>@endif
            @if ($record && $open)<a href="{{ route('panel.garage_jobs.edit', $job) }}" class="btn-secondary">{{ $s('change') }}</a>@endif
            @if ($record && $job->state === 'delivered')<a href="{{ route('panel.garage_jobs.create', ['again' => $job->getKey()]) }}" class="btn-secondary">{{ $s('again') }}</a>@endif
            @if (Access::allows('service.garage.vehicle.view'))<a href="{{ route('panel.garage_vehicles.show', $job->vehicle_id) }}" class="btn-secondary">{{ $s('vehicle') }}</a>@endif
        </div>

        <section class="card"><h2 class="font-semibold">{{ $s('problems') }}</h2>
            @error('reason')<p class="error">{{ $message }}</p>@enderror
            <div class="divide-y divide-gray-100">@foreach ($job->problems as $problem)@include('garage_jobs::partials.problem', ['may' => $record && $working])@endforeach</div>
            @if ($record && $open)<form method="POST" action="{{ route('panel.garage_jobs.problem', $job) }}" class="mt-2 flex items-end gap-2" novalidate>@csrf<div class="min-w-0 flex-1"><x-form.text name="words" :label="$s('add_problem')" maxlength="300" /></div><button type="submit" class="btn-secondary">{{ __('garage_jobs.lines.save') }}</button></form>@endif
            <div class="mt-3 border-t border-gray-100 pt-3 text-sm text-gray-700">
                <p>{{ $s('taken', ['day' => Display::date($job->taken_at->setTimezone('Asia/Dhaka')), 'time' => Display::digits($job->taken_at->setTimezone('Asia/Dhaka')->format('H:i'))]) }}@if ($job->km !== null) · {{ __('garage_jobs.slip.km_value', ['km' => Display::number($job->km)]) }}@endif</p>
                @foreach (['inside', 'marks', 'fuel'] as $one)@if ($job->{$one})<p>{{ $s($one) }}: {{ $job->{$one} }}</p>@endif @endforeach
                @if ($job->note)<p class="whitespace-pre-line">{{ $job->note }}</p>@endif
                @if ($job->earlier)<p><a href="{{ route('panel.garage_jobs.show', $job->earlier) }}" class="underline">{{ $s('earlier', ['n' => $job->earlier->number()]) }}</a>@if ($job->free) · {{ __('garage_jobs.free') }}@endif</p>@endif
                @foreach ($job->getRelation('again') as $one)<p><a href="{{ route('panel.garage_jobs.show', $one) }}" class="underline">{{ $s('later', ['n' => $one->number()]) }}</a></p>@endforeach
                @if ((string) $job->vehicle?->party_id !== (string) $job->party_id)<p class="text-amber-900">{{ $s('owner_now') }}</p>@endif
            </div></section>

        <section class="card" id="lines"><h2 class="font-semibold">{{ __('garage_jobs.lines.title') }}</h2>
            @error('line')<p class="error">{{ $message }}</p>@enderror
            @if ($lines->isEmpty())<p class="mt-1 text-gray-600">{{ __('garage_jobs.lines.none') }}</p>
            @else
                <ul class="mt-1 divide-y divide-gray-100">@foreach ($lines as $line)
                    @php $total = $line->total(); $isFree = in_array((string) $line->getKey(), $free, true); $who = array_column($hands[(string) $line->getKey()] ?? [], 'name'); $short = $line->item_id !== null && isset($stock[$line->item_id]) && $stock[$line->item_id] < Num::parse((string) $line->qty, Num::QTY); @endphp
                    <li class="py-2.5"><div class="{{ $row }}"><span class="min-w-0"><span class="font-medium">{{ $line->name }}</span>@if ($line->qtyText() !== '') × {{ $line->qtyText() }}@endif
                        <span class="block text-sm text-gray-600">{{ __('garage_jobs.kinds.'.$line->kind) }}@if ($line->stage === 'added') · {{ __('garage_jobs.lines.added') }}@endif @if ($line->isDone()) · {{ __('garage_jobs.lines.done') }}@endif @if ($who !== []) · {{ implode(', ', $who) }}@endif</span>
                        @if ($short)<span class="block text-sm text-amber-900">{{ __('garage_jobs.lines.short', ['qty' => Display::quantity(Num::format(max(0, $stock[$line->item_id]), 3)).' '.$line->unit]) }}</span>@endif</span>
                        <span class="shrink-0 text-right">{{ $line->kind === 'own' ? '' : ($isFree ? __('garage_jobs.free') : ($total === null ? __('garage_jobs.lines.no_price') : Money::show($total))) }}</span></div>
                        @if ($change)<details class="mt-1 text-sm"><summary class="cursor-pointer text-emerald-800">{{ __('garage_jobs.lines.change') }}</summary>
                            <form method="POST" action="{{ route('panel.garage_jobs.line.update', $line) }}" class="mt-2 grid grid-cols-2 gap-2" novalidate>@csrf @method('PUT')
                                <label class="col-span-2"><span class="label">{{ $f('name') }}</span><input type="text" name="name" value="{{ $line->name }}" maxlength="120" class="input"></label>
                                <label><span class="label">{{ $f('qty') }}</span><input type="text" inputmode="decimal" name="qty" value="{{ rtrim(rtrim((string) $line->qty, '0'), '.') }}" class="input"></label>
                                @if ($line->kind !== 'own')<label><span class="label">{{ $f('price') }}</span><input type="text" inputmode="decimal" name="price" value="{{ $line->price_paisa === null ? '' : rtrim(rtrim(number_format($line->price_paisa / 100, 2, '.', ''), '0'), '.') }}" class="input"></label>@endif
                                @if (count($about) > 1)<label class="col-span-2"><span class="label">{{ $f('problem_id') }}</span><select name="problem_id" class="input"><option value=""></option>@foreach ($about as $id => $words)<option value="{{ $id }}" @selected((string) $line->problem_id === $id)>{{ $words }}</option>@endforeach</select></label>@endif
                                <div class="col-span-2"><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></div></form>
                            <form method="POST" action="{{ route('panel.garage_jobs.line.drop', $line) }}" class="mt-2">@csrf<button type="submit" class="btn-link !px-0 text-rose-700">{{ __('garage_jobs.lines.drop') }}</button></form></details>@endif</li>
                @endforeach</ul>
                <div class="mt-2 border-t border-gray-200 pt-2"><p class="{{ $row }} text-sm text-gray-700"><span>{{ __('garage_jobs.lines.labour') }}</span><span>{{ Money::show($sums['labour']) }}</span></p><p class="{{ $row }} text-sm text-gray-700"><span>{{ __('garage_jobs.lines.parts') }}</span><span>{{ Money::show($sums['parts']) }}</span></p>
                    @if ($sums['added'] > 0)<p class="{{ $row }} text-sm text-gray-700"><span>{{ __('garage_jobs.lines.vat') }}</span><span>{{ Money::show($sums['added']) }}</span></p>@endif
                    <p class="{{ $row }} text-lg font-semibold"><span>{{ __('garage_jobs.lines.sum') }}</span><span>{{ Money::show($sums['pays']) }}</span></p>
                    @if ($sums['vat'] > 0 && $sums['added'] === 0)<p class="text-sm text-gray-600">{{ __('garage_bills.form.vat', ['sum' => Money::show($sums['vat'])]) }}</p>@endif
                    @if ($sums['open'] > 0)<p class="text-sm text-amber-900">{{ __('garage_jobs.lines.open', ['n' => Display::number($sums['open'])]) }}</p>@endif</div>
            @endif
            @if ($change)
                <h3 class="mt-4 font-semibold">{{ __('garage_jobs.lines.add') }}</h3>
                <details class="mt-2 rounded-lg border border-gray-200 px-3 py-2" @if ($typed === 'labour' && $bad || $typed === null && $lines->isEmpty()) open @endif><summary class="cursor-pointer py-1 font-medium">{{ __('garage_jobs.lines.add_labour') }}</summary>
                    <form method="POST" action="{{ route('panel.garage_jobs.line', $job) }}" class="mt-2 space-y-2" novalidate>@csrf<input type="hidden" name="kind" value="labour">
                        @if ($works->isNotEmpty())<x-form.select name="work_id" :label="$f('work_id')" :options="$works->mapWithKeys(fn ($w) => [(string) $w->getKey() => $w->name.($w->price_paisa === null ? '' : ' · '.Money::show($w->price_paisa))])->all()" />@endif
                        <x-form.text name="name" id="labour_name" :label="$works->isNotEmpty() ? __('garage_jobs.lines.or_name') : $f('name')" maxlength="120" autocomplete="off" /><x-form.number name="price" id="labour_price" :label="__('garage_jobs.works.price')" :help="__('garage_jobs.lines.price_help_work')" />
                        @if (count($about) > 1)<x-form.select name="problem_id" id="labour_problem" :label="$f('problem_id')" :options="$about" />@endif
                        <button type="submit" class="btn-primary">{{ __('garage_jobs.lines.save') }}</button></form></details>
                @if ($goods !== [])<details class="mt-2 rounded-lg border border-gray-200 px-3 py-2" @if ($typed === 'part' && $bad) open @endif><summary class="cursor-pointer py-1 font-medium">{{ __('garage_jobs.lines.add_part') }}</summary>
                    <form method="POST" action="{{ route('panel.garage_jobs.line', $job) }}" class="mt-2 space-y-2" novalidate>@csrf<input type="hidden" name="kind" value="part">
                        <x-form.select name="item_id" :label="$f('item_id')" :options="$goods" /><div class="grid grid-cols-2 gap-3"><x-form.number name="qty" id="part_qty" :label="$f('qty')" value="1" :decimals="3" /><x-form.number name="price" id="part_price" :label="$f('price')" :help="__('garage_jobs.lines.price_help_part')" /></div>
                        @if (count($about) > 1)<x-form.select name="problem_id" id="part_problem" :label="$f('problem_id')" :options="$about" />@endif
                        <p class="help">{{ __('garage_jobs.lines.stock_help') }}</p><button type="submit" class="btn-primary">{{ __('garage_jobs.lines.save') }}</button></form></details>@endif
                <details class="mt-2 rounded-lg border border-gray-200 px-3 py-2" @if (in_array($typed, ['outside', 'own'], true) && $bad) open @endif><summary class="cursor-pointer py-1 font-medium">{{ __('garage_jobs.lines.add_other') }}</summary>
                    <form method="POST" action="{{ route('panel.garage_jobs.line', $job) }}" class="mt-2 space-y-2" novalidate>@csrf
                        <fieldset>@foreach (['outside', 'own'] as $one)<label class="mr-4 inline-flex items-center gap-2 py-2"><input type="radio" name="kind" value="{{ $one }}" @checked(($typed ?? 'outside') === $one || ($one === 'outside' && ! in_array($typed, ['outside', 'own'], true)))> {{ __('garage_jobs.kinds.'.$one) }}</label>@endforeach</fieldset>
                        <x-form.text name="name" id="other_name" :label="$f('name')" maxlength="120" autocomplete="off" /><div class="grid grid-cols-2 gap-3"><x-form.number name="qty" id="other_qty" :label="$f('qty')" value="1" :decimals="3" /><x-form.number name="price" id="other_price" :label="$f('price')" :help="__('garage_jobs.lines.price_help')" /></div>
                        <button type="submit" class="btn-primary">{{ __('garage_jobs.lines.save') }}</button></form></details>
            @endif
            @if ($dropped->isNotEmpty())<details class="mt-3 text-sm"><summary class="cursor-pointer text-gray-600">{{ __('garage_jobs.lines.dropped') }} ({{ Display::number($dropped->count()) }})</summary><ul class="mt-1">@foreach ($dropped as $line)<li class="{{ $row }} items-center py-1.5 text-gray-600"><span>{{ $line->name }}</span>@if ($change)<form method="POST" action="{{ route('panel.garage_jobs.line.drop', $line) }}">@csrf<button type="submit" name="back" value="1" class="btn-link">{{ __('garage_jobs.lines.back') }}</button></form>@endif</li>@endforeach</ul></details>@endif
        </section>

        @if ($last || ($open && ! $job->refused() && ((int) $set['ask_yes'] === 1 || $lines->isNotEmpty())))<section class="card" id="yes"><h2 class="font-semibold">{{ __('garage_jobs.yes.title') }}</h2>
            @foreach ($job->consents as $yes)<p class="text-sm text-gray-700">{{ __('garage_jobs.yes.given', ['day' => Display::date($yes->said_on), 'how' => __('garage_jobs.how.'.$yes->how), 'sum' => Money::show($yes->agreed_paisa)]) }}@if ($sums['added'] > 0 && ! $yes->with_vat) · {{ __('garage_jobs.yes.no_vat') }}@endif @if ($yes->said_by) · {{ __('garage_jobs.yes.given_by', ['name' => $yes->said_by]) }}@endif @if ($yes->words) · {{ $yes->words }}@endif</p>@endforeach
            @if ($asks)<p class="mt-1 text-sm text-amber-900">{{ $last ? __('garage_jobs.yes.more', ['agreed' => Money::show($last->agreed_paisa), 'sum' => Money::show($last->with_vat ? $sums['pays'] : $sums['sum'])]) : __('garage_jobs.yes.waits') }}</p>@endif
            @if ($record && $change && ($asks || $last === null))
                <form method="POST" action="{{ route('panel.garage_jobs.yes', $job) }}" class="mt-3 space-y-3" novalidate>@csrf
                    <x-form.number name="agreed" :label="$f('agreed')" :value="$sums['pays'] > 0 ? rtrim(rtrim(number_format($sums['pays'] / 100, 2, '.', ''), '0'), '.') : null" :help="__($sums['added'] > 0 ? 'garage_jobs.yes.help_vat' : 'garage_jobs.yes.help')" class="text-lg" />
                    <fieldset><legend class="label">{{ $f('how') }}</legend><div class="flex flex-wrap gap-x-4">@foreach (__('garage_jobs.how') as $key => $words)<label class="inline-flex items-center gap-2 py-2"><input type="radio" name="how" value="{{ $key }}" @checked(old('how', 'here') === $key)> {{ $words }}</label>@endforeach</div>@error('how')<p class="error">{{ $message }}</p>@enderror</fieldset>
                    <details @if ($errors->hasAny(['said_by', 'said_on', 'yes_words'])) open @endif><summary class="cursor-pointer text-sm text-emerald-800">{{ $f('said_by') }}, {{ $f('said_on') }}</summary><div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.text name="said_by" :label="$f('said_by')" maxlength="60" :help="__('garage_jobs.yes.said_by_help')" /><x-form.date name="said_on" :label="$f('said_on')" :value="$today" /></div><div class="mt-2"><x-form.text name="yes_words" :label="$f('yes_words')" maxlength="200" /></div></details>
                    @if ($early)<x-form.checkbox name="start" :label="__('garage_jobs.yes.start')" :checked="true" />@endif
                    <button type="submit" class="btn-primary !py-3">{{ __('garage_jobs.yes.save') }}</button></form>
            @endif
            @if ($record && $early && $change)<details class="mt-3 border-t border-gray-100 pt-3" @if ($errors->hasAny(['why', 'fee'])) open @endif><summary class="cursor-pointer text-rose-700">{{ __('garage_jobs.yes.no_title') }}</summary><p class="help">{{ __('garage_jobs.yes.no_help') }}</p>
                <form method="POST" action="{{ route('panel.garage_jobs.no', $job) }}" class="mt-2 space-y-2" novalidate>@csrf<x-form.text name="why" :label="$f('why')" maxlength="200" /><x-form.number name="fee" :label="$f('fee')" :help="__('garage_jobs.yes.fee_help')" /><button type="submit" class="btn-secondary">{{ __('garage_jobs.yes.no') }}</button></form></details>@endif
        </section>@endif

        @include('garage_mechanics::partials.hands', ['closed' => ! $change, 'line' => null])
        @if ($open)@include('garage_warranties::partials.job')@endif
        @include('garage_bills::partials.job')
        @if ($billing && $job->step === 'ready' && ! $needsBill)<section class="card"><h2 class="font-semibold">{{ __('garage_jobs.give.title') }}</h2><p class="help">{{ __($lines->where('kind', '!=', 'own')->isEmpty() ? 'garage_jobs.give.nothing' : 'garage_jobs.give.bill_there') }}</p>
            <form method="POST" action="{{ route('panel.garage_jobs.deliver', $job) }}" class="mt-2 space-y-3" novalidate>@csrf<div class="grid gap-3 sm:grid-cols-2"><x-form.date name="given_on" :label="$f('given_on')" :value="$today" /><x-form.text name="taken_by" :label="$f('taken_by')" maxlength="60" :help="__('garage_jobs.give.taken_by_help')" /></div><button type="submit" class="btn-primary !py-3">{{ __('garage_jobs.give.save') }}</button></form></section>@endif
        @if ($job->state === 'delivered')<section class="card text-sm"><p>{{ $s('delivered', ['day' => Display::date($job->delivered_on)]) }}@if ($job->taken_by) · {{ $s('taken_by', ['name' => $job->taken_by]) }}@endif</p>
            @if ($billing)<form method="POST" action="{{ route('panel.garage_jobs.undeliver', $job) }}" class="mt-1">@csrf<button type="submit" class="btn-link !px-0">{{ __('garage_jobs.give.undo') }}</button></form>@endif</section>@endif

        @if ($open)<section class="card text-sm"><h2 class="font-semibold">{{ $s('text') }}</h2><p class="mt-2 select-all whitespace-pre-line rounded-lg bg-gray-50 px-3 py-2">{{ $text }}</p><p class="help">{{ $s('text_help') }}</p></section>
            @include('garage_reminders::partials.job')@endif
        @include('garage_jobs::partials.moves')
        <p class="text-sm text-gray-600">@if ($job->creator){{ $s('by_whom', ['name' => $job->creator->name]) }}@endif @if (Access::allows('core.party.party.view')) <a href="{{ route('panel.parties.show', $job->party_id) }}" class="underline">{{ $s('customer') }}</a>@endif</p>
        @if ($manage && $open)<details class="text-sm" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-rose-700">{{ __('garage_jobs.cancel.title') }}</summary><p class="help">{{ __('garage_jobs.cancel.help') }}</p><form method="POST" action="{{ route('panel.garage_jobs.cancel', $job) }}" class="mt-2 flex gap-2">@csrf<input type="text" name="reason" maxlength="200" class="input" placeholder="{{ $f('reason') }}" aria-label="{{ $f('reason') }}"><button type="submit" class="btn-secondary shrink-0">{{ __('garage_jobs.cancel.save') }}</button></form></details>@endif
    </div>
</x-layouts.panel>
