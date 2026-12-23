{{-- M40.03 One sheet: rounds, ticket books, costs, cash, and what became of it (/panel/bus_sheets/{id}). Needs what BusSheetController::show gives. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Str;
    $edit = $sheet->isDraft() && $open && Access::allows('transport.city_bus.sheet.create'); $books = $sheet->tickets->where('kind', 'book'); $byRound = $sheet->tickets->whereNotNull('bus_round_id')->groupBy('bus_round_id');
@endphp
<x-layouts.panel :title="Vehicles::label($sheet->asset)">
    <a href="{{ route('panel.bus_sheets.index', ['day' => $sheet->day->toDateString()]) }}" class="btn-link !px-0">← {{ __('city_bus.title') }}</a>
    <div class="mb-3 mt-1 flex flex-wrap items-start justify-between gap-2">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ Vehicles::label($sheet->asset) }}</h1><p class="text-sm text-gray-600">{{ Display::date($sheet->day) }}@if ($sheet->shift !== 'full') · {{ __('city_bus.shifts.'.$sheet->shift) }}@endif</p></div>
        @include('city_bus::partials.state', ['state' => $sheet->state])
    </div>
    @foreach ($watch as $words)<p class="mb-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $words }}</p>@endforeach

    @if ($sheet->state === 'stood')
        <section class="card mb-4"><p class="font-medium">{{ __('city_bus.reasons.'.$sheet->stood_reason) }}</p>@if ($sheet->note)<p class="mt-1 text-sm text-gray-700">{{ $sheet->note }}</p>@endif</section>
    @else
        <section class="card mb-4">
            @include('city_bus::partials.sums', ['s' => $sums])
            <p class="mt-2 text-sm text-gray-600">{{ implode(' · ', array_filter([$sheet->conductor ? __('city_bus.fields.conductor_id').': '.$sheet->conductor->name : null, $sheet->driver ? __('city_bus.fields.driver_id').': '.$sheet->driver->displayName() : null, $sheet->helper ? __('city_bus.fields.helper_id').': '.$sheet->helper->name : null, $sums['rounds'] > 0 ? __('city_bus.sums.rounds', ['count' => Display::number($sums['rounds'])]) : null, $sums['count'] > 0 ? __('city_bus.sums.count', ['count' => Display::number($sums['count'])]) : null])) }}</p>
        </section>

        <section class="card mb-4 scroll-mt-4" id="rounds" aria-labelledby="rounds-title">
            <h2 id="rounds-title" class="mb-2 font-semibold">{{ __('city_bus.parts.rounds') }}</h2>
            @if ($sheet->rounds->isNotEmpty())
                <ul class="mb-3 divide-y divide-gray-100 text-sm">
                    @foreach ($sheet->rounds as $round)
                        @php $of = $byRound->get($round->id, collect()); @endphp
                        <li class="flex items-start justify-between gap-3 py-2">
                            <div class="min-w-0"><p class="font-medium">{{ __('city_bus.position', ['number' => Display::number($round->position)]) }}@if ($round->busRoute) · {{ $round->busRoute->name }}@endif @if ($round->out_at || $round->in_at) · {{ Display::digits(($round->clock('out_at') ?? '…').' – '.($round->clock('in_at') ?? '…')) }}@endif</p>
                                <p class="text-xs text-gray-600">{{ $of->map(fn ($t) => $t->kind === 'sum' ? __('city_bus.sum_line').($t->count ? ' ('.__('city_bus.sums.count', ['count' => Display::number($t->count)]).')' : '') : trim(($t->name ? $t->name.' ' : '').__('city_bus.ticket_line', ['count' => Display::number($t->count), 'fare' => Money::show($t->fare_paisa)])))->implode(', ') }}@if ($round->note) · {{ $round->note }}@endif</p></div>
                            <div class="shrink-0 text-right"><span class="font-medium">{{ Money::show((int) $of->sum('amount_paisa')) }}</span>
                                @if ($edit)<form method="POST" action="{{ route('panel.bus_sheets.rounds.destroy', [$sheet, $round]) }}">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-xs text-red-700">{{ __('city_bus.actions.remove') }}</button></form>@endif</div>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($edit)
                <p class="help mb-2">{{ __('city_bus.help.round') }}</p>
                @if ($routes->isNotEmpty())<nav class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('city_bus.fields.route_id') }}">@foreach ($routes as $r)<a href="{{ route('panel.bus_sheets.show', [$sheet, 'route' => $r->id]) }}#rounds" @if ($route?->is($r)) aria-current="page" @endif @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $route?->is($r), 'border-gray-200 bg-white text-gray-700' => ! $route?->is($r)])>{{ $r->name }}</a>@endforeach</nav>@endif
                @php $mine = old('form') === 'round'; @endphp
                <form method="POST" action="{{ route('panel.bus_sheets.rounds.store', $sheet) }}" class="space-y-3" novalidate>
                    @csrf<input type="hidden" name="form" value="round"><input type="hidden" name="key" value="{{ $mine ? old('key') : Str::uuid() }}"><input type="hidden" name="route_id" value="{{ $route?->id }}">
                    @if ($mine && $errors->hasAny(['round', 'route_id', 'fares']))<p class="error" role="alert">{{ $errors->first('round') ?: $errors->first('route_id') ?: $errors->first('fares') }}</p>@endif
                    @if ($route && $route->fares !== [])
                        <ul class="divide-y divide-gray-100 rounded-lg border border-gray-200">
                            @foreach ($route->fares as $i => $fare)
                                <li class="grid grid-cols-[1fr_7rem] items-center gap-2 px-3 py-2">
                                    <label for="fare-{{ $i }}" class="text-sm">{{ $fare['name'] ?: __('bus_routes.fares.ticket') }} · {{ Money::show((int) $fare['paisa']) }}</label>
                                    <input type="text" id="fare-{{ $i }}" name="fares[{{ $i }}][count]" value="{{ $mine ? Display::number(old('fares.'.$i.'.count')) : '' }}" inputmode="numeric" autocomplete="off" placeholder="{{ __('city_bus.cols.count') }}" @class(['input text-right', 'input-error' => $mine && $errors->has('fares.'.$i.'.count')])>
                                    <input type="hidden" name="fares[{{ $i }}][name]" value="{{ $fare['name'] }}"><input type="hidden" name="fares[{{ $i }}][price]" value="{{ Money::toTaka((int) $fare['paisa']) }}">
                                    @if ($mine && $errors->has('fares.'.$i.'.count'))<p class="error col-span-2">{{ $errors->first('fares.'.$i.'.count') }}</p>@endif
                                </li>
                            @endforeach
                        </ul>
                    @elseif ($route)<p class="help">{{ __('city_bus.help.no_fares') }}</p>@endif
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        @include('city_bus::partials.box', ['form' => 'round', 'type' => 'number', 'name' => 'round_sum', 'label' => __('city_bus.fields.round_sum'), 'value' => null, 'help' => null])
                        @include('city_bus::partials.box', ['form' => 'round', 'type' => 'number', 'name' => 'round_count', 'label' => __('city_bus.fields.round_count'), 'value' => null, 'help' => null])
                        @include('city_bus::partials.box', ['form' => 'round', 'type' => 'time', 'name' => 'out_at', 'label' => __('city_bus.fields.out_at'), 'value' => null, 'help' => null])
                        @include('city_bus::partials.box', ['form' => 'round', 'type' => 'time', 'name' => 'in_at', 'label' => __('city_bus.fields.in_at'), 'value' => null, 'help' => null])
                    </div>
                    <button type="submit" class="btn-secondary">+ {{ __('city_bus.actions.add_round') }}</button>
                </form>
            @elseif ($sheet->rounds->isEmpty())<p class="text-sm text-gray-600">—</p>@endif
        </section>

        @if ($books->isNotEmpty() || $edit)
            <section class="card mb-4 scroll-mt-4" id="books" aria-labelledby="books-title">
                <h2 id="books-title" class="mb-2 font-semibold">{{ __('city_bus.parts.books') }}</h2>
                @if ($books->isNotEmpty())
                    <ul class="mb-3 divide-y divide-gray-100 text-sm">
                        @foreach ($books as $t)
                            <li class="flex items-start justify-between gap-3 py-2">
                                <div class="min-w-0"><p>{{ trim(($t->name ? $t->name.' ' : '').__('city_bus.ticket_line', ['count' => Display::number($t->count), 'fare' => Money::show($t->fare_paisa)])) }}</p><p class="text-xs text-gray-600">{{ implode(' · ', array_filter([$t->series, __('city_bus.book_line', ['first' => Display::digits((string) $t->first_no), 'last' => Display::digits((string) $t->last_no)]), $t->returned ? __('city_bus.book_back', ['count' => Display::number($t->returned)]) : null, $t->bus_round_id ? __('city_bus.position', ['number' => Display::number($sheet->rounds->firstWhere('id', $t->bus_round_id)?->position)]) : __('city_bus.whole_day')])) }}</p></div>
                                <div class="shrink-0 text-right"><span class="font-medium">{{ Money::show($t->amount_paisa) }}</span>@if ($edit)<form method="POST" action="{{ route('panel.bus_sheets.tickets.destroy', [$sheet, $t]) }}">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-xs text-red-700">{{ __('city_bus.actions.remove') }}</button></form>@endif</div>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($edit)
                    <details @if (old('form') === 'book') open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-emerald-800">+ {{ __('city_bus.actions.add_book') }}</summary>
                        <p class="help mb-2">{{ __('city_bus.help.book') }}</p>
                        <form method="POST" action="{{ route('panel.bus_sheets.books.store', $sheet) }}" class="grid grid-cols-2 gap-3 sm:grid-cols-4" novalidate>
                            @csrf<input type="hidden" name="form" value="book"><input type="hidden" name="key" value="{{ old('form') === 'book' ? old('key') : Str::uuid() }}">
                            @foreach (['book_fare' => true, 'first_no' => true, 'last_no' => true, 'returned' => false] as $name => $must)@include('city_bus::partials.box', ['form' => 'book', 'type' => 'number', 'name' => $name, 'label' => __('city_bus.fields.'.$name), 'value' => null, 'needed' => $must, 'help' => null])@endforeach
                            @include('city_bus::partials.box', ['form' => 'book', 'type' => 'text', 'name' => 'series', 'label' => __('city_bus.fields.series'), 'value' => null, 'needed' => false, 'max' => 20, 'help' => null])
                            @include('city_bus::partials.box', ['form' => 'book', 'type' => 'text', 'name' => 'book_name', 'label' => __('city_bus.fields.book_name'), 'value' => null, 'needed' => false, 'max' => 60, 'help' => null])
                            @if ($sheet->rounds->isNotEmpty())@include('city_bus::partials.box', ['form' => 'book', 'type' => 'select', 'name' => 'round_id', 'label' => __('city_bus.fields.round_id'), 'options' => $sheet->rounds->mapWithKeys(fn ($r) => [$r->id => __('city_bus.position', ['number' => Display::number($r->position)])])->all(), 'empty' => __('city_bus.whole_day'), 'value' => null, 'needed' => false, 'help' => null])@endif
                            <div class="col-span-2 sm:col-span-4"><button type="submit" class="btn-secondary">{{ __('city_bus.actions.add_book') }}</button></div>
                        </form>
                    </details>
                @endif
            </section>
        @endif

        @if ($edit)
            <form method="POST" action="{{ route('panel.bus_sheets.update', $sheet) }}" id="money" class="scroll-mt-4" novalidate>
                @csrf @method('PUT')<input type="hidden" name="form" value="money">
                @include('city_bus::sheets._money', ['last' => null, 'needed' => false])
            </form>
        @else
            <section class="card mb-4" aria-labelledby="money-title">
                <h2 id="money-title" class="mb-2 font-semibold">{{ __('city_bus.parts.money') }}</h2>
                <ul class="divide-y divide-gray-100 text-sm">
                    @if ($sum = \App\Modules\CityBus\Support\SheetMath::daySum($sheet))<li class="flex justify-between gap-3 py-1.5"><span>{{ __('city_bus.sums.tickets') }} ({{ __('city_bus.whole_day') }})</span><span>{{ Money::show($sum->amount_paisa) }}</span></li>@endif
                    @foreach (array_keys(\App\Modules\CityBus\Support\BusSettings::COSTS) as $kind)@if ($cost = $sheet->costs->firstWhere('kind', $kind))<li class="flex justify-between gap-3 py-1.5"><span>{{ __('city_bus.costs.'.$kind) }}@if ($cost->percent_bp) ({{ __('city_bus.percent_of', ['percent' => \App\Modules\CityBus\Support\Owners::percent($cost->percent_bp)]) }})@endif @if ($cost->note) · {{ $cost->note }}@endif</span><span>{{ Money::show($cost->amount_paisa) }}</span></li>@endif @endforeach
                    @if ($sheet->account)<li class="flex justify-between gap-3 py-1.5"><span>{{ __('city_bus.fields.account_id') }}</span><span>{{ app()->getLocale() === 'en' ? $sheet->account->name_en : $sheet->account->name_bn }}</span></li>@endif
                    @if ($sheet->diff_paisa)<li class="flex justify-between gap-3 py-1.5"><span>{{ __($sheet->diff_paisa < 0 ? 'city_bus.short_to.'.$sheet->short_to : 'city_bus.over_to.'.$sheet->over_to) }}@if ($sheet->diff_reason) · {{ $sheet->diff_reason }}@endif</span><span>{{ Money::show($sheet->diff_paisa) }}</span></li>@endif
                </ul>
                @if ($sheet->note)<p class="mt-2 text-sm text-gray-700">{{ $sheet->note }}</p>@endif
            </section>
        @endif
    @endif

    @if ($sheet->state === 'closed')
        <section class="card mb-4 text-sm">
            <p>{{ __('city_bus.help.closed') }}</p>
            <p class="mt-1 text-gray-600">{{ __('city_bus.fields.closed_by') }}: {{ $sheet->closer?->name ?? '—' }}, {{ Display::date($sheet->closed_at?->setTimezone('Asia/Dhaka')) }}@if ($sheet->voucher) · <a href="{{ route('panel.vouchers.show', $sheet->voucher) }}" class="btn-link !px-0">{{ __('city_bus.actions.voucher', ['number' => Display::digits($sheet->voucher->number)]) }}</a>@endif</p>
            @if ($sheet->diff_paisa < 0 && $sheet->short_to === 'conductor' && $sheet->voucher?->party_id)<p class="mt-2">{{ __('city_bus.help.due') }} @allowed('core.sales.collection.create')<a href="{{ route('panel.collections.create', ['party' => $sheet->voucher->party_id]) }}" class="btn-link !px-0">{{ __('city_bus.actions.collect') }}</a>@endallowed</p>@endif
            <p class="help mt-2">{{ __('city_bus.help.party_link') }}</p>
        </section>
        @if ($shared)<p class="card mb-4 text-sm text-gray-700">{{ __('city_bus.help.shared') }}</p>
        @elseif (! $open)<p class="card mb-4 text-sm text-gray-700">{{ __('city_bus.help.day_over') }}</p>
        @elseif (Access::allows('transport.city_bus.sheet.close'))
            @if ($blocked)<p class="text-sm text-gray-500">{{ $blocked }}</p>
            @else
                <details class="card" id="more" @if ($errors->has('reason')) open @endif>
                    <summary class="cursor-pointer font-medium text-red-700">{{ __('city_bus.actions.reopen') }}</summary>
                    <p class="help">{{ __('city_bus.help.reopen') }}</p>
                    <form method="POST" action="{{ route('panel.bus_sheets.reopen', $sheet) }}" class="mt-2 space-y-3" novalidate>@csrf<x-form.textarea name="reason" :label="__('city_bus.fields.reason')" required minlength="{{ $reason[0] }}" maxlength="{{ $reason[1] }}" /><button type="submit" class="btn-danger">{{ __('city_bus.actions.reopen') }}</button></form>
                </details>
            @endif
        @endif
    @elseif (Access::allows('transport.city_bus.sheet.create'))
        @if ($errors->has('sheet') && old('form') !== 'money')<p class="error" role="alert">{{ $errors->first('sheet') }}</p>@endif
        <form method="POST" action="{{ route('panel.bus_sheets.destroy', $sheet) }}" onsubmit="return confirm(@js(__('city_bus.confirm_drop')))">@csrf @method('DELETE')<button type="submit" class="btn-danger">{{ __('city_bus.actions.drop') }}</button></form>
    @endif
</x-layouts.panel>
