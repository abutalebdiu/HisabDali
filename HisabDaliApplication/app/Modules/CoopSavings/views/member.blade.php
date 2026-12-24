{{-- M49.02 The savings of one member (/panel/coop_savings/member/…). Needs what MemberSavingController::show gives. Added by hand (batch 30). --}}
@php
    use App\Modules\CoopSavings\Models\CoopSavingRow;
    use App\Modules\CoopSavings\Support\Savings;
    use App\Modules\CoopSavings\Support\SheetList;
    use App\Modules\Ledger\Support\Money;
    use App\Modules\RegularDues\Support\DuePlans;
    use App\Support\Display;
    $freqs = ['weekly' => __('regular_dues.freqs.weekly'), 'monthly' => __('regular_dues.freqs.monthly')];
    $say = fn (int $paisa) => preg_replace('/\.00$/', '', Money::toTaka($paisa));
@endphp
<x-layouts.panel :title="$party->name.': '.__('coop_savings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $row->number ? Display::number($row->number).'. ' : '' }}{{ $party->name }}</h1>
    @include('coop_savings::partials.nav')
    <div class="card mb-4 max-w-3xl">
        <p class="text-sm text-gray-600">{{ __('coop_savings.member.balance') }}</p><p class="text-2xl font-semibold tabular-nums">{{ SheetList::sum($row->balance) }}</p>
        @if ($series[Savings::SECOND] !== 0)<p class="text-sm text-gray-700">@foreach ($series as $key => $sum){{ $states[$key]['name'] ?? Savings::name($key) }}: {{ SheetList::sum($sum) }}@if (! $loop->last) · @endif @endforeach</p>@endif
        @forelse ($states as $s)<p class="mt-1 text-sm">{{ $s['name'] }}: {{ SheetList::rate($s['now']) }} · @include('coop_savings::partials.state', ['state' => $s])</p>@empty<p class="mt-1 text-sm text-gray-600">{{ __('coop_savings.no_rate') }}</p>@endforelse
        @unless ($now)<p class="mt-1 text-sm text-amber-800">{{ __('coop_savings.member.former') }}</p>@endunless
        <p class="mt-3 flex flex-wrap gap-2">@if ($may['manage'] && $row->balance > 0)<a href="{{ route('panel.coop_savings.back', $party) }}" class="btn-secondary">{{ __('coop_savings.buttons.back') }}</a>@endif
            <a href="{{ route('panel.coop_savings.member.print', $party) }}" class="btn-secondary">{{ __('coop_savings.buttons.print') }}</a>
            @if (Route::has('panel.coop_members.show'))@allowed('community.association.member.view')<a href="{{ route('panel.coop_members.show', $party) }}" class="btn-secondary">{{ __('coop_savings.member.page') }}</a>@endallowed @endif</p>
    </div>
    @if ($now && $may['record'])
        <form method="POST" action="{{ route('panel.coop_savings.store') }}" class="card mb-4 max-w-3xl space-y-3" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="one" value="{{ $party->getKey() }}">
            <h2 class="font-semibold">{{ __('coop_savings.member.take') }}</h2>
            @error('rows')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
            <div class="grid gap-3 sm:grid-cols-2">
                <x-form.number :name="'rows['.$row->id.'][main]'" :label="$states['main']['name'] ?? __('coop_savings.series.main')" :value="$row->ask > 0 ? $say($row->ask) : null" :help="__('coop_savings.member.zero_help')" />
                @isset($states['second'])<x-form.number :name="'rows['.$row->id.'][second]'" :label="$states['second']['name']" :value="$row->ask_second > 0 ? $say($row->ask_second) : null" />@endisset
                <x-form.number :name="'rows['.$row->id.'][fine]'" :label="__('coop_savings.fields.fine')" :value="$row->fine['paisa'] > 0 ? $say($row->fine['paisa']) : null" />
                @if ($set['fine_reason'] && $row->fine['paisa'] > 0)<x-form.text :name="'rows['.$row->id.'][why]'" :label="__('coop_savings.sheet.why')" maxlength="120" />@endif
                <x-form.date name="day" :label="__('coop_savings.fields.day')" :value="$today" required />
                <x-form.select name="account_id" :label="__('coop_savings.fields.account_id')" :options="$accounts" :value="$account" required />
            </div>
            <button type="submit" class="btn-primary">{{ __('coop_savings.buttons.take_one') }}</button>
        </form>
    @endif
    @if ($text)<details class="card mb-4 max-w-3xl text-sm"><summary class="cursor-pointer font-medium">{{ __('coop_savings.dues.words') }}</summary><div class="mt-2">@include('coop_savings::partials.copy', ['text' => $text, 'id' => 'dues_text'])</div></details>@endif

    @if ($may['manage'])
        @foreach (Savings::SERIES as $key)
            @php $s = $states[$key] ?? null; $plan = $s['now'] ?? null; $mine = old('series') === $key; @endphp
            @continue(! $now && $plan === null)
            <details class="card mb-3 max-w-3xl text-sm" @if (($mine && $errors->any()) || ($key === 'main' && $plan === null)) open @endif><summary class="cursor-pointer font-medium">{{ $key === 'main' ? __('coop_savings.member.rate') : ($s['name'] ?? __('coop_savings.member.second')) }}</summary>
                @if ($now)<form method="POST" action="{{ route('panel.coop_savings.member.rate', $party) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf<input type="hidden" name="series" value="{{ $key }}">
                    @if ($key === 'second' && $plan === null)<x-form.text name="name" :id="'name_'.$key" :label="__('coop_savings.fields.name')" :value="$s['name'] ?? null" :help="__('coop_savings.member.second_help')" maxlength="60" />@endif
                    <x-form.number name="sum" :id="'sum_'.$key" :label="__('coop_savings.fields.each')" :value="$plan ? $say($plan->amount_paisa) : ($key === 'main' && $set['saving_usual_paisa'] ? $say($set['saving_usual_paisa']) : null)" required />
                    <x-form.select name="freq" :id="'freq_'.$key" :label="__('coop_savings.fields.freq')" :options="$freqs" :value="$plan ? DuePlans::freq($plan) : $set['saving_freq']" required />
                    <x-form.date name="from" :id="'from_'.$key" :label="__('coop_savings.fields.from')" :value="$today" :help="__('coop_savings.member.from_help')" required />
                    @php $opening = (int) (((array) ($s['plans'] ?? collect())->first()?->getAttribute('attributes'))['opening_paisa'] ?? 0); @endphp
                    @if ($s === null || $plan !== null)<x-form.number name="opening" :id="'opening_'.$key" :label="__('coop_savings.fields.opening')" :value="$opening > 0 ? $say($opening) : null" :help="__('coop_savings.member.opening_help')" />@endif
                    <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('coop_savings.buttons.'.($plan ? 'change' : 'start')) }}</button></div>
                </form>@endif
                @if ($plan)
                    <form method="POST" action="{{ route('panel.coop_savings.member.let_off', $party) }}" class="mt-4 grid items-end gap-3 border-t border-gray-100 pt-3 sm:grid-cols-3" novalidate>@csrf<input type="hidden" name="series" value="{{ $key }}">
                        @php $days = collect($s['unpaid'])->reject(fn ($u) => $u['opening'])->pluck('day')->when($s['next'], fn ($c) => $c->push($s['next']['day']))->mapWithKeys(fn ($d) => [$d => SheetList::date($d)])->all(); @endphp
                        <x-form.select name="day" :id="'off_'.$key" :label="__('coop_savings.member.let_off')" :options="$days" required /><x-form.text name="why" :id="'why_'.$key" :label="__('coop_savings.fields.why')" maxlength="120" />
                        <button type="submit" class="btn-secondary">{{ __('coop_savings.buttons.let_off') }}</button>
                    </form>
                    <form method="POST" action="{{ route('panel.coop_savings.member.stop', $party) }}" class="mt-4 grid items-end gap-3 border-t border-gray-100 pt-3 sm:grid-cols-3" novalidate>@csrf<input type="hidden" name="series" value="{{ $key }}">
                        <x-form.date name="last_day" :id="'last_'.$key" :label="__('coop_savings.fields.last_day')" :value="$today" required /><button type="submit" class="btn-secondary">{{ __('coop_savings.buttons.stop') }}</button><p class="help">{{ __('coop_savings.member.stop_help') }}</p>
                    </form>
                @endif
                @foreach ($s['plans'] ?? [] as $p)@foreach ((array) (((array) $p->getAttribute('attributes'))['let_off'] ?? []) as $offDay => $offWhy)
                    <form method="POST" action="{{ route('panel.coop_savings.member.let_off', $party) }}" class="mt-2 flex flex-wrap items-center gap-2">@csrf<input type="hidden" name="series" value="{{ $key }}"><input type="hidden" name="day" value="{{ $offDay }}"><input type="hidden" name="back" value="1"><span>{{ __('coop_savings.member.off', ['date' => SheetList::date($offDay), 'why' => $offWhy]) }}</span><button type="submit" class="btn-link">{{ __('coop_savings.buttons.let_off_back') }}</button></form>
                @endforeach @endforeach
            </details>
        @endforeach
    @endif

    <h2 class="mb-2 mt-5 font-semibold">{{ __('coop_savings.member.entries') }}</h2>
    @if ($entries->isEmpty())<p class="card max-w-3xl text-sm text-gray-600">{{ __('coop_savings.member.none') }}</p>@else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($entries as $e) @php $stands = $e->stands(); @endphp
            <li class="px-4 py-3"><div class="flex justify-between gap-3"><span class="min-w-0"><span class="block font-medium">{{ Display::date($e->day) }} · {{ __('coop_savings.lines.'.($e->voucher?->voucher_type === 'coop_profit_pay' ? 'profit' : $e->way)) }}@if ($e->series === Savings::SECOND) ({{ $states['second']['name'] ?? Savings::name('second') }})@endif</span>
                @if ($e->fine_paisa > 0)<span class="block text-gray-600">{{ __('coop_savings.sheets.with_fine', ['sum' => SheetList::sum($e->fine_paisa)]) }}</span>@endif
                @if (! $stands)<span class="block text-red-700">{{ __('coop_savings.undone') }}: {{ $e->voucher?->reversal_reason }}</span>@endif</span>
                <span class="shrink-0 text-right"><span @class(['font-semibold tabular-nums', 'line-through' => ! $stands])>{{ $e->way === CoopSavingRow::OUT ? '−' : '' }}{{ SheetList::sum($e->saving_paisa + $e->fine_paisa) }}</span>@if ($e->way === CoopSavingRow::IN && $stands && $e->sheet_id)<a href="{{ route('panel.coop_savings.receipt', $e) }}" class="block text-xs underline">{{ __('coop_savings.buttons.receipt') }}</a>@endif</span></div>
                @if ($stands && $mayUndo && $e->sheet_id)@include('coop_savings::partials.undo', ['action' => route('panel.coop_savings.row.undo', $e), 'title' => __('coop_savings.buttons.undo'), 'id' => $e->getKey(), 'one' => true])@endif</li>
        @endforeach</ul>
        <div class="mt-3">{{ $entries->links() }}</div>
    @endif
    @if ($backs->contains(fn ($b) => $b->state === 'waiting'))<p class="mt-3 text-sm"><a href="{{ route('panel.coop_savings.backs') }}" class="underline">{{ __('coop_savings.backs.waiting_here') }}</a></p>@endif
</x-layouts.panel>
