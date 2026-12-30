{{-- M85.03 Costs and work that stand on the pond: "এই খরচ কোন চক্রের?", and what was said to be for a cycle that is over. Needs $pond, $loose (BeforeFish::loose of this pond, or null), $said (BeforeFish::afterwards). Added by hand (batch 48). --}}
@php
    use App\Modules\FishDaily\Support\PondCosts; use App\Modules\FishDaily\Support\Ponds as Water; use App\Modules\Ledger\Support\Money; use App\Modules\Livestock\Support\StockPick; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $c = fn (string $k, array $v = []) => __('fish_daily.of_cycle.'.$k, $v); $mayWrite = Access::allows('agri.livestock.record.create') && $pond->asset->isActive(); $sees = StockPick::seesCost();
    $line = fn (object $x) => implode(' · ', array_filter([Display::date(CarbonImmutable::parse($x->day)).': '.PondCosts::said($x->kind, $x->words), $sees ? Money::show($x->paisa) : null]));
@endphp
@if ($loose !== null)
    <section class="card text-sm" id="of-cycle"><h2 class="text-base font-semibold">{{ $c('which') }}</h2><p class="mt-1 text-gray-600">{{ $c('loose_help') }}</p>
        @if ($mayWrite)<form method="POST" action="{{ route('panel.fish_daily.care.said', $pond) }}" class="mt-3 space-y-3" novalidate>@csrf @endif
            <ul class="space-y-1">
                @foreach ($loose['records'] as $r)<li><label class="flex items-start gap-2 py-1">@if ($mayWrite)<input type="checkbox" name="records[]" value="{{ $r->getKey() }}" class="mt-0.5 h-5 w-5" @checked(in_array((string) $r->getKey(), (array) old('records', []), true))>@endif<span>{{ Display::date($r->done_on) }}: @include('livestock::partials.what', ['r' => $r])</span></label></li>@endforeach
                @foreach ($loose['costs'] as $x)<li><label class="flex items-start gap-2 py-1">@if ($mayWrite)<input type="checkbox" name="costs[]" value="{{ $x->voucher_id }}" class="mt-0.5 h-5 w-5" @checked(in_array((string) $x->voucher_id, (array) old('costs', []), true))>@endif<span>{{ $line($x) }}</span></label></li>@endforeach
            </ul>
            @if ($mayWrite)@error('records')<p class="error" role="alert">{{ $message }}</p>@enderror
            <x-form.select name="of_cycle" :label="$c('for')" :options="$loose['cycles']->mapWithKeys(fn ($b) => [(string) $b->getKey() => Water::dated($b)])->all()" :value="$loose['cycles']->count() === 1 ? $loose['cycles'][0]->getKey() : null" required />
            <button type="submit" class="btn-secondary">{{ $c('save') }}</button></form>@endif
    </section>
@endif
@foreach ($said as $s)
    <section class="card text-sm"><h2 class="font-semibold">{{ $c('said', ['who' => Water::dated($s['batch'])]) }}</h2>
        <ul class="mt-1 space-y-1 text-gray-700">@foreach ($s['records'] as $r)<li>{{ Display::date($r->done_on) }}: @include('livestock::partials.what', ['r' => $r])</li>@endforeach @foreach ($s['costs'] as $x)<li>{{ $line($x) }}</li>@endforeach</ul>
        @if ($mayWrite)<form method="POST" action="{{ route('panel.fish_daily.care.part', $s['batch']) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary">{{ __('fish_daily.before.part') }}</button></form>@endif
    </section>
@endforeach
