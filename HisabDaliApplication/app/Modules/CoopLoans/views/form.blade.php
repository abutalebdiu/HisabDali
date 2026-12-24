{{-- M49.03 A member asks for a loan. Needs what CoopLoanController::create or edit gives: $loan, $party, $sure, $members, $boxes, $today, $key. The sums are worked out on the next page, before anybody decides. Added by hand (batch 30). --}}
@php use App\Modules\CoopLoans\Models\CoopLoan; use App\Modules\Ledger\Support\Money; $new = ! $loan->exists; $f = fn (string $k) => __('coop_loans.fields.'.$k); $h = fn (string $k) => __('coop_loans.help.'.$k); $names = fn (string $list, array $keys) => array_combine($keys, array_map(fn ($k) => __('coop_loans.'.$list.'.'.$k), $keys)); @endphp
<x-layouts.panel :title="$new ? __('coop_loans.form.title') : __('coop_loans.form.edit', ['number' => $loan->numberLabel()])">
    <p class="mb-2 text-sm"><a href="{{ $new ? route('panel.coop_loans.index') : route('panel.coop_loans.show', $loan) }}" class="btn-link !px-0">← {{ $new ? __('coop_loans.title') : $loan->numberLabel() }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $new ? __('coop_loans.form.title') : __('coop_loans.form.edit', ['number' => $loan->numberLabel()]) }}</h1>
    @if ($members === [])<p class="card text-gray-700">{{ __('coop_loans.form.no_members') }}</p>
    @else
    <form method="POST" action="{{ $new ? route('panel.coop_loans.store') : route('panel.coop_loans.update', $loan) }}" class="max-w-2xl space-y-4" novalidate autocomplete="off">
        @csrf @unless ($new) @method('PUT') @endunless @if ($key)<input type="hidden" name="form_key" value="{{ $key }}">@endif
        @error('coop')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
        <section class="card space-y-4"><h2 class="font-semibold">{{ __('coop_loans.form.who') }}</h2>
            <x-form.select name="party_id" :label="$f('party_id')" :options="$members" :value="$party" required />
            <div class="grid gap-4 sm:grid-cols-2"><x-form.number name="amount" :label="$f('amount')" :value="$new ? null : Money::toTaka($loan->amount_paisa)" :help="$h('amount')" required /><x-form.date name="asked_on" :label="$f('asked_on')" :value="$new ? $today : $loan->asked_on->toDateString()" :max="$today" required /></div>
            <x-form.text name="purpose" :label="$f('purpose')" :value="$loan->purpose" maxlength="200" />
        </section>
        <section class="card space-y-4"><h2 class="font-semibold">{{ __('coop_loans.form.back_title') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2"><x-form.select name="freq" :label="$f('freq')" :options="$names('freq', CoopLoan::FREQS)" :value="$loan->freq" required /><x-form.number name="count" :decimals="0" :label="$f('count')" :value="$new ? null : $loan->count" :help="$h('count')" /></div>
            <div class="grid gap-4 sm:grid-cols-2"><x-form.select name="charge_kind" :label="$f('charge_kind')" :options="$names('charge_kinds', CoopLoan::CHARGES)" :value="$new ? null : $loan->charge_kind" required /><x-form.number name="charge" :label="$f('charge')" :value="$new || $loan->charge_kind === 'none' ? null : ($loan->charge_kind === 'percent' ? $loan->charge_bp / 100 : Money::toTaka($loan->charge_paisa))" /></div>
            <p class="help">{{ $h('charge') }}</p>
        </section>
        <section class="card space-y-3"><h2 class="font-semibold">{{ $f('guarantors') }}</h2><p class="help">{{ $h('guarantors') }} {{ $h('told_nobody') }}</p>
            @error('guarantors')<p class="error" role="alert">{{ $message }}</p>@enderror
            <div class="grid gap-4 sm:grid-cols-2">@for ($i = 0; $i < $boxes; $i++)<x-form.select :name="'guarantors['.$i.']'" :label="__('coop_loans.form.surety_n', ['n' => \App\Support\Display::number($i + 1)])" :options="$members" :value="$sure[$i] ?? null" />@endfor</div>
            <x-form.textarea name="note" :label="$f('note')" :value="$loan->note" maxlength="500" rows="2" />
        </section>
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('coop_loans.form.'.($new ? 'save' : 'edit_save')) }}</button>
    </form>
    @endif
</x-layouts.panel>
