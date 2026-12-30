{{-- M50.06 One line of the book, with the last three digits of a mobile. Needs $visit (with flat), $me, $may, $big (the button "left" stands here). Added by hand (batch 51). --}}
@php use App\Modules\GateBook\Models\GateVisit; use App\Modules\GateBook\Support\Visits; use App\Support\Display; $state = $visit->state(); $end = $visit->mobileEnd(); $right = Visits::right($visit, $me); @endphp
<li class="px-4 py-3">
    @if ($state === GateVisit::REMOVED)
        <p class="text-sm text-gray-500"><strong>{{ $visit->place() }}</strong> · {{ __('gate_book.list.removed') }} · {{ __('gate_book.list.in', ['time' => GateVisit::clock($visit->in_at)]) }}</p>
        @if ($visit->reason !== null && $may['view'])<p class="break-words text-xs text-gray-500">{{ __('gate_book.list.reason', ['reason' => $visit->reason]) }}</p>@endif
    @else
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0 flex-1">
                <p class="break-words"><strong class="text-emerald-800">{{ $visit->place() }}</strong> · <span class="font-medium">{{ $visit->name }}</span></p>
                <p class="text-sm text-gray-700">{{ $visit->kindLabel() }} · {{ __('gate_book.list.people', ['n' => Display::number($visit->people)]) }}@if ($end !== '') · <span class="whitespace-nowrap">{{ $end }}</span>@endif</p>
                <p class="text-sm text-gray-600">{{ __('gate_book.list.in', ['time' => GateVisit::clock($visit->in_at)]) }}@if ($state === GateVisit::OUT) · {{ __('gate_book.list.out', ['time' => GateVisit::clock($visit->out_at)]) }}@endif</p>
                @if ($state === GateVisit::NOT_WRITTEN)<p class="text-sm text-amber-800">{{ __('gate_book.list.not_written') }}</p>@endif
                @if ($visit->reason !== null && $may['view'])<p class="break-words text-xs text-gray-500">{{ __('gate_book.list.reason', ['reason' => $visit->reason]) }}</p>@endif
            </div>
            @if ($big && $may['create'] && $state === GateVisit::INSIDE)<form method="POST" action="{{ route('panel.gate_book.out', $visit) }}" class="shrink-0">@csrf<button type="submit" class="btn-primary">{{ __('gate_book.list.left') }}</button></form>@endif
        </div>
        <div class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
            @if ($right !== null)<a href="{{ route('panel.gate_book.edit', $visit) }}" class="btn-link !px-0">{{ __('gate_book.list.edit') }}</a>@endif
            @if ($state === GateVisit::OUT && Visits::mayBack($visit, $me))<form method="POST" action="{{ route('panel.gate_book.back', $visit) }}">@csrf<button type="submit" class="btn-link !px-0">{{ __('gate_book.list.back') }}</button></form>@endif
            @if ($end !== '' && $may['number'])<form method="POST" action="{{ route('panel.gate_book.number', $visit) }}">@csrf<button type="submit" class="btn-link !px-0">{{ __('gate_book.list.number') }}</button></form>@endif
        </div>
    @endif
</li>
