{{-- M83.04 One paper: what was given, what waits, what the company said. Needs what MedReturnController::show gives. Written by hand (batch 46). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\Num; use App\Modules\Stock\Support\StockQty; use App\Support\Display; use Carbon\CarbonImmutable;
    $lines = $paper->lines->keyBy(fn ($l) => (string) $l->id); $answers = $paper->answers->filter->stands()->values(); $waiting = in_array($figure['state'], ['waiting', 'part'], true);
    $days = (int) $paper->given_on->diffInDays(CarbonImmutable::parse($today), false);
@endphp
<x-layouts.panel :title="__('med_returns.paper_no', ['no' => Display::number($paper->number)])">
    <a href="{{ route('panel.med_returns.index') }}" class="btn-link !px-0">← {{ __('med_returns.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $paper->party->name }}</h1>
    <p class="mb-3 text-sm text-gray-700">{{ __('med_returns.paper_no', ['no' => Display::number($paper->number)]) }} · {{ Display::date($paper->given_on) }} · <span @class(['font-medium', 'text-amber-800' => $waiting, 'text-emerald-700' => $figure['state'] === 'done'])>{{ __('med_returns.states.'.$figure['state']) }}</span>@if ($waiting && $days > 0) · {{ __('med_returns.days', ['n' => Display::number($days)]) }}@endif
        @if ($paper->given_to)<span class="block">{{ __('med_returns.page.to', ['name' => $paper->given_to]) }}</span>@endif @if ($paper->note)<span class="block">{{ $paper->note }}</span>@endif</p>
    @error('reason')<p class="error mb-3">{{ $message }}</p>@enderror
    @if ($paper->stands())
        <div class="mb-4 flex flex-wrap gap-2">
            @if ($waiting && $mayWrite)<a href="{{ route('panel.med_returns.answer', $paper) }}" class="btn-primary">{{ __('med_returns.page.write') }}</a>@endif
            <a href="{{ route('panel.med_returns.paper', $paper) }}" class="btn-secondary">{{ __('med_returns.page.print') }}</a>
        </div>
    @endif
    <section class="card mb-4 text-sm"><h2 class="mb-1 font-semibold">{{ __('med_returns.page.given') }}</h2>
        <ul class="divide-y divide-gray-100">
            @foreach ($paper->lines as $line)
                @php $left = $open[(string) $line->id]['qty']; @endphp
                <li class="flex items-start justify-between gap-3 py-2"><span class="min-w-0"><span class="block font-medium">{{ $line->item->name }}</span><span class="block text-gray-600">{{ __('med_returns.create.batch', ['no' => $line->lot->lot_no]) }}@if ($line->lot->expires_on) · {{ __('med_returns.create.ends', ['day' => Display::date($line->lot->expires_on)]) }}@endif · {{ __('med_returns.why.'.$line->why) }}</span></span>
                    <span class="shrink-0 text-right"><span class="block font-medium">{{ StockQty::text($line->item, $line->qty_base) }}</span>@if ($mayCost)<span class="block text-xs text-gray-600">{{ __('med_returns.cost', ['sum' => Money::show($line->cost_paisa)]) }}</span>@endif
                        @if ($paper->stands())<span @class(['block text-xs', 'text-amber-800' => $left > 0, 'text-emerald-700' => $left <= 0])>{{ $left > 0 ? __('med_returns.page.waits', ['qty' => StockQty::text($line->item, Num::format($left, 3))]) : __('med_returns.page.settled') }}</span>@endif</span></li>
            @endforeach
        </ul>
        @if ($mayCost)<p class="mt-2 flex justify-between gap-3 border-t border-gray-200 pt-2"><span>{{ __('med_returns.waits_cost') }}</span><span class="font-semibold">{{ Money::show($paper->stands() ? $figure['cost'] : 0) }}</span></p>@endif
    </section>
    <section class="mb-4"><h2 class="mb-2 font-semibold">{{ __('med_returns.page.said') }}</h2>
        @if ($answers->isEmpty())<p class="card text-sm text-gray-600">{{ __('med_returns.page.none_said') }}</p>@endif
        @foreach ($answers as $answer)
            <article class="card mb-3 space-y-1 text-sm"><h3 class="font-medium">{{ Display::date($answer->answered_on) }}</h3>
                <ul>@foreach ($answer->lines as $a)
                    @php $line = $lines[(string) $a->line_id]; @endphp
                    <li class="py-1">{{ $line->item->name }}: {{ StockQty::text($line->item, $a->qty_base) }} · <span class="font-medium">{{ __('med_returns.how_short.'.$a->how) }}</span>
                        @if ($a->how === 'goods')<span class="block text-gray-600">{{ __('med_returns.page.came', ['qty' => StockQty::text($line->item, $a->came_base)]) }}@if ($a->came_lot) · {{ __('med_returns.create.batch', ['no' => $a->came_lot]) }}@endif @if ($a->came_expires_on) · {{ __('med_returns.create.ends', ['day' => Display::date($a->came_expires_on)]) }}@endif @if ($mayCost) · {{ __('med_returns.page.worth', ['sum' => Money::show((int) $a->came_paisa)]) }}@endif</span>@endif</li>
                @endforeach</ul>
                @if ($answer->less_paisa)<p>{{ __('med_returns.page.less', ['sum' => Money::show($answer->less_paisa)]) }}</p>@endif @if ($answer->cash_paisa)<p>{{ __('med_returns.page.cash', ['sum' => Money::show($answer->cash_paisa)]) }}</p>@endif
                @if ($answer->note)<p class="text-gray-700">{{ $answer->note }}</p>@endif
                @if ($expiry && $answer->lines->contains('how', 'back'))<p><a href="{{ route('panel.expiry_watch.index', ['tab' => 'over']) }}" class="btn-link !px-0">{{ __('med_returns.page.to_expiry') }}</a></p>@endif
                @if ($mayWrite)<details><summary class="cursor-pointer text-gray-600">{{ __('med_returns.page.undo_answer') }}</summary><form method="POST" action="{{ route('panel.med_returns.answer.undo', [$paper, $answer]) }}" class="mt-2 flex flex-wrap items-end gap-2">@csrf<label class="grow text-xs">{{ __('med_returns.fields.reason') }}<input type="text" name="reason" class="input mt-1" minlength="10" maxlength="200" required><span class="help">{{ __('med_returns.help.reason') }}</span></label><button type="submit" class="btn-secondary">{{ __('med_returns.page.undo_answer') }}</button></form></details>@endif
            </article>
        @endforeach
    </section>
    @if ($paper->stands() && $mayWrite)
        <details class="card text-sm"><summary class="cursor-pointer text-gray-600">{{ __('med_returns.page.undo') }}</summary>
            @if ($answers->isNotEmpty())<p class="mt-2">{{ __('med_returns.page.answers_first') }}</p>
            @else<p class="mt-2">{{ __('med_returns.page.undo_help') }}</p><form method="POST" action="{{ route('panel.med_returns.undo', $paper) }}" class="mt-2 flex flex-wrap items-end gap-2">@csrf<label class="grow text-xs">{{ __('med_returns.fields.reason') }}<input type="text" name="reason" class="input mt-1" minlength="10" maxlength="200" required><span class="help">{{ __('med_returns.help.reason') }}</span></label><button type="submit" class="btn-secondary">{{ __('med_returns.page.undo') }}</button></form>@endif
        </details>
    @endif
</x-layouts.panel>
