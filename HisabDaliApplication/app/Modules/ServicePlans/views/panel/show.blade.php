{{-- M81.16 A yearly contract for the provider: yes or no, visits, money taken, an early end and what goes back. The whole address and the number of the buyer only after a yes. Needs $c, $difference (a renewal), $methods. Added by hand (batch 48). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServicePlans\Support\Contracts; use App\Modules\ServicePlans\Support\ContractVisits; use App\Modules\ServicePlans\Support\ContractWords; use App\Support\Display; use Illuminate\Support\Str;
    $s = fn (string $key, array $fill = []) => __('service_contracts.show.'.$key, $fill); $b = fn (string $key, array $fill = []) => __('service_contracts.back.'.$key, $fill); $f = fn (string $key) => __('service_contracts.fields.'.$key);
    $may = App\Support\Access\Access::allows('commerce.service.plan.manage'); $now = ContractWords::now($c, buyer: false); $left = $c->visits->where('kind', 'visit')->where('state', '!=', 'done')->count(); $owed = $c->owed();
    $ways = collect($methods)->mapWithKeys(fn ($m) => [$m => __('service_contracts.methods.'.$m)])->all(); $phone = $c->ran() ? $c->user?->localMobile() : null;
@endphp
<x-layouts.panel :title="__('service_contracts.one', ['number' => Display::digits($c->number)])">
    <p class="mb-2 text-sm"><a href="{{ route('panel.service_contracts.index') }}" class="btn-link !px-0">← {{ __('service_contracts.title') }}</a></p>
    <div class="mb-3 flex flex-wrap items-center gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ $c->planName() }}</h1>@include('service_plans::partials.state')<span class="font-mono text-sm text-gray-500">{{ Display::digits($c->number) }}</span></div>
    @error('contract')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
    @if ($now)<p class="card mb-4 bg-amber-50 text-sm text-amber-900">{{ $now }}@if ($c->ran() && $left > 0) {{ $s('not_done', ['n' => Display::number($left)]) }}@endif</p>@endif

    @if ($c->state === 'asked' && $may)
        <section class="card mb-4 space-y-3">
            <p class="text-sm text-gray-700">{{ $s('accept_note') }}</p>
            <form method="POST" action="{{ route('panel.service_contracts.accept', $c->number) }}">@csrf<button type="submit" class="btn-primary h-12">{{ $s('accept') }}</button></form>
            <details @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ $s('refuse') }}</summary>
                <form method="POST" action="{{ route('panel.service_contracts.refuse', $c->number) }}" class="mt-2 max-w-lg space-y-2" novalidate>@csrf<x-form.text name="reason" id="refuse_reason" :label="$f('reason')" required maxlength="200" /><button type="submit" class="btn-danger">{{ $s('refuse') }}</button></form></details>
        </section>
    @endif
    @if ($difference !== null)<section class="card mb-4"><p class="mb-2 text-sm"><a href="{{ route('panel.service_contracts.show', $c->renewedFrom->number) }}" class="btn-link !px-0">{{ $s('renews', ['number' => Display::digits($c->renewedFrom->number)]) }}</a></p>@include('service_plans::partials.difference')</section>@endif

    @if ($c->state === 'cancelled' && $c->ran())
        <section class="card mb-4"><h2 class="mb-3 font-semibold">{{ $b('title') }}</h2>
            @include('service_plans::partials.back')
            @if ($may && $c->settled_at === null)
                <form method="POST" action="{{ route('panel.service_contracts.back', $c->number) }}" class="mt-3 flex max-w-lg flex-wrap items-end gap-2" novalidate>@csrf<div class="min-w-0 flex-1"><x-form.number name="back" :label="$f('back')" :value="Money::toTaka((int) ($c->back_paisa ?? $c->back_worked_paisa))" :help="$b('offer_note')" required /></div><button type="submit" class="btn-secondary">{{ $b('offer') }}</button></form>
                @if (Contracts::mayGiveBack($c))<form method="POST" action="{{ route('panel.service_contracts.give', $c->number) }}" class="mt-3 flex max-w-lg flex-wrap items-end gap-2" novalidate>@csrf<div class="min-w-0 flex-1"><x-form.select name="method" id="give_method" :label="$f('method')" :options="$ways" value="cash" required /></div><button type="submit" class="btn-primary">{{ $b('give') }}</button></form>@endif
            @elseif ($may && $c->back_paisa > 0)
                <details class="mt-3"><summary class="cursor-pointer text-sm text-gray-600">{{ $b('undo') }}</summary><form method="POST" action="{{ route('panel.service_contracts.undo_back', $c->number) }}" class="mt-2 max-w-lg space-y-2" novalidate>@csrf<x-form.text name="reason" id="undo_back_reason" :label="$f('reason')" required maxlength="200" /><button type="submit" class="btn-secondary">{{ $s('undo') }}</button></form></details>
            @endif
        </section>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        @if ($c->ran())
            <section class="card"><h2 class="mb-1 font-semibold">{{ $s('visits') }}</h2>@include('service_plans::partials.visits', ['panel' => true])</section>
            <section class="card"><h2 class="mb-2 font-semibold">{{ $s('money') }}</h2>
                @include('service_plans::partials.sums', ['receipt' => 'panel.service_contracts.receipt', 'undo' => $may && ! $c->backIsSettled()])
                @if ($may && $owed > 0)
                    <details class="mt-3 border-t border-gray-100 pt-3" @if ($errors->hasAny(['amount', 'method', 'taken_on', 'note'])) open @endif><summary class="cursor-pointer font-medium text-emerald-700">{{ $s('take') }}</summary>
                        <form method="POST" action="{{ route('panel.service_contracts.take', $c->number) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf<input type="hidden" name="form_key" value="{{ Str::uuid() }}">
                            <x-form.number name="amount" :label="$f('amount')" :value="Money::toTaka($owed)" required /><x-form.select name="method" :label="$f('method')" :options="$ways" value="cash" required /><x-form.date name="taken_on" :label="$f('taken_on')" :value="now('Asia/Dhaka')->toDateString()" required /><x-form.text name="note" :label="$f('note')" maxlength="200" />
                            <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ $s('take_button') }}</button></div></form></details>
                @endif
                <p class="mt-3 text-xs text-gray-500">{{ $s($c->in_books ? 'books' : 'no_books') }}</p>
            </section>
        @endif
        <section class="card lg:col-span-2">
            <h2 class="mb-3 font-semibold">{{ __('service_contracts.terms.title') }}</h2>
            <dl class="mb-3 grid gap-x-6 gap-y-2 border-b border-gray-100 pb-3 text-sm sm:grid-cols-[11rem_1fr]">
                <dt class="text-gray-500">{{ $s('buyer') }}</dt><dd>{{ $c->ran() ? $c->buyer_name : W::firstName((string) $c->buyer_name) }}@if ($phone) · <a href="tel:{{ $phone }}" class="font-medium text-emerald-700 hover:underline">{{ Display::digits($phone) }}</a>@endif @if ($c->service_office_id)<span class="block text-xs text-gray-500">{{ $s('office') }}</span>@endif</dd>
                <dt class="text-gray-500">{{ $s('service') }}</dt><dd>{{ $c->serviceLabel() }}</dd>
                <dt class="text-gray-500">{{ $s('units') }}</dt><dd><ul class="list-disc pl-5">@foreach ($c->units as $unit)<li>{{ $unit->name }}</li>@endforeach</ul></dd>
                <dt class="text-gray-500">{{ $s('where') }}</dt><dd class="break-words">@if ($c->ran() && $c->address !== ''){{ Display::digits($c->address) }}, @endif{{ W::place($c->district, $c->upazila) }}@unless ($c->ran())<span class="block text-xs text-gray-500">{{ $s('address_later') }}</span>@endunless</dd>
                <dt class="text-gray-500">{{ $s('term') }}</dt><dd>@if ($c->ran()){{ $s('term_dates', ['from' => Display::date($c->starts_on), 'to' => Display::date($c->ends_on)]) }}@else{{ $s('wish') }}: {{ ContractVisits::month($c->wish_month) }}@endif</dd>
                <dt class="text-gray-500">{{ __('service_contracts.terms.price') }}</dt><dd class="font-medium">{{ Money::show($c->unit_paisa) }} × {{ Display::number($c->units_count) }} = {{ Money::show($c->price_paisa) }}</dd>
                @if (filled($c->words))<dt class="text-gray-500">{{ $s('words') }}</dt><dd class="whitespace-pre-line break-words">{{ $c->ran() ? $c->words : W::covered($c->words) }}</dd>@endif
            </dl>
            @include('service_plans::partials.terms', ['terms' => (array) $c->terms])
            <div class="mt-4">@include('service_plans::partials.text')</div>
            @if ($c->ran())<p class="mt-3 text-sm"><a href="{{ route('panel.service_contracts.print', $c->number) }}" class="btn-link !px-0">{{ $s('print') }}</a></p>@endif
        </section>
    </div>
    @if ($may && $c->isActive())
        <details class="card mt-4"><summary class="cursor-pointer font-medium text-red-700">{{ $s('end') }}</summary><p class="mt-2 text-sm text-gray-600">{{ $s('end_note') }}</p>
            <form method="POST" action="{{ route('panel.service_contracts.end', $c->number) }}" class="mt-3 max-w-lg space-y-3" novalidate>@csrf<x-form.text name="reason" id="end_reason" :label="$f('reason')" required maxlength="200" /><button type="submit" class="btn-danger">{{ $s('end_button') }}</button></form></details>
    @endif
</x-layouts.panel>
