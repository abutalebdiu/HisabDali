{{-- M30.02 One batch or cycle. Needs $batch, $unit, $heads, $figures, $waiting, $next, $weights, $deaths, $records, $cost, $kinds, $today, $formKey. Added by hand (batch 25). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Livestock\Support\StockPick; use App\Modules\Livestock\Support\UnitFigures; use App\Support\Display; use Carbon\CarbonImmutable;
    $op = $batch->operation; $runs = $batch->isRunning(); $pond = $unit->isPond(); $key = 'b-'.$batch->getKey(); $until = $runs ? $today : ($op->ends_on?->toDateString() ?? $today); $age = $batch->ageOn($until);
    $count = fn (int $n) => __('livestock.now.heads', ['n' => Display::number($n)]);
    $cells = [[__($pond ? 'livestock.now.alive_fish' : 'livestock.now.alive'), $count($heads->alive)]];
    if ($age !== null) $cells[] = [__('livestock.now.age'), UnitFigures::span(intdiv($age, 30), $age)];
    if ($heads->dead > 0) $cells[] = [__('livestock.now.dead'), $count($heads->dead)];
    if ($heads->sold > 0) $cells[] = [__('livestock.now.sold'), $count($heads->sold)];
    if ($figures && $figures['weight'] !== null) $cells[] = [__('livestock.now.weight_one'), __('livestock.now.kg', ['n' => Display::quantity($figures['weight'])])];
    if ($figures && $figures['eggs'] + $figures['broken'] > 0) $cells[] = [__('livestock.now.eggs_week'), $count($figures['eggs'])];
    if ($figures && $figures['milk'] > 0) $cells[] = [__('livestock.now.milk_week'), __('livestock.now.litre', ['n' => Display::quantity($figures['milk'])])];
    foreach ($figures['feed'] ?? [] as $u => $q) $cells[] = [__('livestock.now.feed_month'), StockPick::amount($q, $u)];
    if ($cost !== null) $cells[] = [__('livestock.now.cost'), Money::signed($cost)];
@endphp
<x-layouts.panel :title="$op->title">
    <a href="{{ route('panel.livestock.show', $unit) }}" class="btn-link !px-0">← {{ $unit->label() }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $unit->asset->name }}: {{ $op->title }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ implode(' · ', array_filter([$op->code, Display::date($op->starts_on), $runs ? __('livestock.now.day', ['n' => Display::number(1 + (int) $op->starts_on->startOfDay()->diffInDays(CarbonImmutable::parse($today)))]) : __('livestock.batch_done', ['day' => Display::date($op->ends_on)]), $batch->breed, $batch->source])) }}</p>
    @if ($deaths)<p class="mb-3 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900" role="status">{{ __($pond ? 'livestock.many_deaths_fish' : 'livestock.many_deaths', ['day' => Display::date(CarbonImmutable::parse($deaths['day'])), 'dead' => Display::number($deaths['dead']), 'of' => Display::number($deaths['of'])]) }}</p>@endif
    @include('livestock::partials.waiting')
    @include('livestock::partials.numbers')
    @if (! $runs && ! $pond)@include('livestock::partials.late')@else @include('livestock::partials.write', ['of' => $key]) @endif
    @if ($runs)
        <p class="mb-4 flex flex-wrap gap-2">
            @if (Route::has('panel.livestock_books.trades.create'))@allowed('agri.livestock.money.create')<a href="{{ route('panel.livestock_books.trades.create', ['kind' => 'sale', 'of' => $key]) }}" class="btn-secondary">{{ __('livestock.whys.sold') }}</a>@endallowed @endif
            @if (Route::has('panel.livestock_books.finish'))@allowed('agri.livestock.unit.manage')<a href="{{ route('panel.livestock_books.finish', $batch) }}" class="btn-secondary">{{ __($pond ? 'livestock.cycle_finish' : 'livestock.batch_finish') }}</a>@endallowed @endif
        </p>
    @endif
    @if ($batch->kinds->isNotEmpty())
        <section class="card mb-4" aria-labelledby="kinds"><h2 id="kinds" class="font-semibold">{{ __('livestock.kinds_now') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($batch->kinds as $k)<li class="flex justify-between gap-3 py-2"><span>{{ $k->name }}</span><span>{{ $count(max(0, $heads->kinds[(string) $k->getKey()] ?? 0)) }}</span></li>@endforeach @if (($heads->kinds[''] ?? 0) !== 0)<li class="flex justify-between gap-3 py-2 text-gray-600"><span>{{ __('livestock.kind_none') }}</span><span>{{ Display::number($heads->kinds['']) }}</span></li>@endif</ul>
        </section>
    @endif
    @include('livestock::partials.next', ['of' => $key])
    @foreach ($weights as $fishName => $line)@include('livestock::partials.line', ['weights' => $line, 'of' => (string) $fishName])@endforeach
    <section class="card mb-4" aria-labelledby="last"><h2 id="last" class="font-semibold">{{ __('livestock.last') }}</h2>
        @if ($records->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('livestock.last_none') }}</p>@else @include('livestock::partials.records')<a href="{{ route('panel.livestock.records.index', ['of' => $key]) }}" class="btn-link !px-0">{{ __('livestock.all_records') }}</a>@endif
    </section>
    @allowed('agri.livestock.unit.manage')
        @if ($runs)
            <details class="card mb-3 max-w-3xl" @if ($errors->has('rows') || $errors->has('rows.*') || $errors->has('done_on')) open @endif><summary class="cursor-pointer font-medium text-emerald-800">+ {{ __('livestock.batch_add') }}</summary>
                <form method="POST" action="{{ route('panel.livestock.batches.add', $batch) }}" class="mt-3 space-y-3" novalidate>@csrf
                    <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
                    @include('livestock::batches._rows', ['rows' => $pond ? 3 : 1, 'open' => $pond ? 3 : 1])
                    <div class="grid gap-3 sm:grid-cols-2"><x-form.date name="done_on" :label="__('livestock.fields.done_on')" :value="$today" :max="$today" required />
                        <x-form.select name="why" :label="__('livestock.fields.why')" :options="collect(['bought', 'born', 'had'])->mapWithKeys(fn ($w) => [$w => __('livestock.whys.'.$w)])->all()" value="bought" :help="__('livestock.help.bought')" /></div>
                    <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
                </form>
            </details>
            <details class="card mb-3 max-w-3xl" @if ($errors->has('found') || $errors->has('kind_id')) open @endif><summary class="cursor-pointer font-medium text-emerald-800">{{ __('livestock.batch_count') }}</summary>
                <form method="POST" action="{{ route('panel.livestock.batches.count', $batch) }}" class="mt-3 grid items-end gap-3 sm:grid-cols-3" novalidate>@csrf
                    @if ($pond && $batch->kinds->count() > 1)<x-form.select name="kind_id" :label="__('livestock.fields.kind_id')" :options="$batch->kinds->pluck('name', 'id')->all()" required />@endif
                    <x-form.number name="found" :label="__('livestock.fields.found')" :decimals="0" required />
                    <button type="submit" class="btn-primary justify-center">{{ __('ui.save') }}</button>
                    <p class="help sm:col-span-3">{{ __('livestock.help.found') }}</p>
                </form>
            </details>
        @endif
        <details class="card mb-3 max-w-3xl" @if ($errors->has('title')) open @endif><summary class="cursor-pointer font-medium text-emerald-800">{{ __('livestock.batch_edit') }}</summary>
            <form method="POST" action="{{ route('panel.livestock.batches.update', $batch) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>@csrf @method('PUT')
                <x-form.text name="title" :label="__('livestock.fields.title')" :value="$op->title" maxlength="100" required />
                <x-form.text name="source" :label="__('livestock.fields.source')" :value="$batch->source" maxlength="120" />
                @if (! $pond)<x-form.text name="breed" :label="__('livestock.fields.breed')" :value="$batch->breed" maxlength="80" />@endif
                <x-form.number name="age_days" :label="__('livestock.fields.age_days')" :value="$batch->age_days" :decimals="0" />
                <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button></div>
            </form>
        </details>
        @if (! $runs)
            <details class="card max-w-3xl" @error('reason') open @enderror><summary class="cursor-pointer font-medium text-emerald-800">{{ __('livestock.batch_reopen') }}</summary>
                <form method="POST" action="{{ route('panel.livestock.batches.reopen', $batch) }}" class="mt-3 space-y-3" novalidate>@csrf
                    <x-form.textarea name="reason" :label="__('livestock.fields.reason')" required minlength="10" maxlength="200" />
                    <button type="submit" class="btn-primary">{{ __('livestock.batch_reopen') }}</button>
                </form>
            </details>
        @endif
    @endallowed
</x-layouts.panel>
