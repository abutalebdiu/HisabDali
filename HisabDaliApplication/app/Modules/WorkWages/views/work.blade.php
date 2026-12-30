{{-- M70.03, M71.03, M72.03 "কাজ লিখুন" and the latest work (/panel/…_wages/work?order=…). Needs what WorkEntryController::index gives; no sum without $money. Added by hand (batch 42). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\WorkWages\Models\WorkEntry; use App\Support\Display;
    $pieces = \App\Modules\WorkWages\Support\Trades::hasPieces($trade);
    $kind = ! $pieces || old('kind') === 'job' || (old('kind') === null && $trade === 'furniture') ? 'job' : 'piece';
@endphp
<x-layouts.panel :title="__('work_wages.work.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('work_wages.work.title') }}</h1>
    @include('work_wages::partials.nav', ['at' => 'work'])
    @if ($mayRecord && $names === [] && $hrOn)<p class="card mb-4 max-w-3xl text-sm">{{ \App\Modules\WorkWages\Support\Trades::words('work.no_names', $trade) }}</p>
    @elseif ($mayRecord && $names !== [])
        <form method="POST" action="{{ route($base.'work.store') }}" class="card mb-5 max-w-3xl space-y-4" novalidate>@csrf <input type="hidden" name="form_key" value="{{ is_string(old('form_key')) ? old('form_key') : $formKey }}">
            <p class="text-sm text-gray-600">{{ \App\Modules\WorkWages\Support\Trades::words('work.help', $trade) }}@if ($trade === 'brick') {{ __('work_wages.work.brick_help') }}@endif</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select name="party_id" :label="__('work_wages.fields.party_id')" :options="$names" required />
                <x-form.date name="work_day" :label="__('work_wages.fields.work_day')" :value="$today" :max="$today" required />
            </div>
            @if ($pieces)<fieldset><legend class="label">{{ __('work_wages.fields.kind') }}</legend><div class="grid gap-2 sm:grid-cols-2">@foreach (['piece', 'job'] as $one)<label class="flex min-h-12 items-center gap-2 rounded-lg border border-gray-300 px-3 py-2"><input type="radio" name="kind" value="{{ $one }}" class="h-5 w-5 text-emerald-600" @checked($kind === $one)> {{ __('work_wages.kinds.'.$one) }}</label>@endforeach</div>@error('kind')<p class="error">{{ $message }}</p>@enderror</fieldset>@else<input type="hidden" name="kind" value="job">@endif
            <div class="grid gap-4 sm:grid-cols-2">
                @if ($goods !== [])<x-form.select name="item_id" :label="__('work_wages.fields.item_id')" :options="$goods" />@endif
                @if ($pieces)@include('work_wages::partials.step_field', ['name' => 'step', 'label' => __('work_wages.fields.step')])
                <x-form.number name="qty" :label="__('work_wages.fields.qty')" :decimals="3" class="text-lg" />@endif
                @if ($manage)<x-form.number name="sum" :label="__('work_wages.fields.sum')" :help="__('work_wages.work.job_help')" class="text-lg" />@else<p class="help self-end">{{ __('work_wages.work.sum_later') }}</p>@endif
                <x-form.text name="work_words" :label="__('work_wages.fields.work_words')" maxlength="120" />
                @if ($orders !== [])<x-form.select name="operation_id" :label="__('work_wages.for_order.'.$trade)" :options="$orders" :value="$order ?? ($trade === 'brick' ? array_key_first($orders) : null)" />@endif
            </div>
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
    @endif

    <section class="max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('work_wages.work.list') }}</h2>
        @if ($rows->isEmpty())<p class="card text-sm text-gray-600">{{ __('work_wages.work.none') }}</p>
        @else
            <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($rows as $e)
                <li class="px-4 py-3"><div class="flex flex-wrap justify-between gap-3"><span class="min-w-0"><span class="font-medium">{{ $e->party?->name }}</span> · {{ $e->label() }} <span class="font-semibold tabular-nums">{{ $e->howMuch() }}</span><span class="block text-gray-600">{{ implode(' · ', array_filter([Display::date($e->day), $e->operation ? Display::digits($e->operation->code) : null, $e->isReckoned() ? __('work_wages.reckoned') : null])) }}</span></span>
                    @if ($money)<span class="shrink-0 text-right tabular-nums">@if ($e->amount_paisa !== null){{ $e->kind === WorkEntry::PIECE && $e->amount_paisa === 0 ? __('work_wages.by_day') : Money::signed($e->amount_paisa) }}@elseif ($e->kind === WorkEntry::JOB && $manage)@include('work_wages::partials.agree', ['entry' => $e])@else<span class="text-amber-900">{{ __('work_wages.'.($e->kind === WorkEntry::JOB ? 'no_sum' : 'no_rate')) }}</span>@endif</span>@endif</div>
                    @if ($mayRecord && ! $e->isReckoned())@if ($e->source_type === WorkEntry::HAND || $e->kind === WorkEntry::DAY)<details class="mt-1"><summary class="cursor-pointer text-xs text-red-700">{{ __('work_wages.buttons.drop') }}</summary><form method="POST" action="{{ route($base.'work.drop', $e) }}" class="mt-1 flex flex-wrap items-center gap-2">@csrf<span class="help !mt-0">{{ __('work_wages.work.drop_help') }}</span><button type="submit" class="btn-danger">{{ __('work_wages.buttons.drop') }}</button></form></details>
                    @elseif ($e->source_type !== null)<p class="help">{{ __('work_wages.work.from_paper', ['what' => __('work_wages.work.papers.'.(in_array($e->source_type, ['factory_run', 'furniture_run', 'garage_bill_line'], true) ? $e->source_type : 'other'))]) }}</p>@endif @endif</li>
            @endforeach</ul>
            <div class="mt-3">{{ $rows->links() }}</div>
        @endif
    </section>
</x-layouts.panel>
