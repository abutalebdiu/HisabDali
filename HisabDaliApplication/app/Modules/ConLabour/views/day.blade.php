{{-- M45.03 What is written of one site and day. Needs $project, $day, $rows, $details. Added by hand (batch 28). --}}
@php
    use App\Modules\ConLabour\Support\ConLabourSettings; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $date = Display::date(\Illuminate\Support\Carbon::parse($day)); $manage = Access::allows('service.contractor.labour.manage');
@endphp
<x-layouts.panel :title="$project->name.' · '.$date">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_labour.index') }}" class="btn-link !px-0">← {{ __('con_labour.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $date }}</h1><p class="text-gray-700">{{ $project->name }}</p></div>
        @if ($project->isOpen())@allowed('service.contractor.labour.record')<a href="{{ route('panel.con_labour.sheet', ['project' => $project->getKey(), 'day' => $day]) }}" class="btn-secondary">+ {{ __('con_labour.buttons.sheet') }}</a>@endallowed @endif
    </div>
    @error('labour')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
    @if ($rows->isEmpty())
        <p class="card text-gray-600">{{ __('con_labour.day.none') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">
            @foreach ($rows as $row) @php $d = $details[(string) $row->getKey()] ?? null; @endphp
                <li class="flex items-start justify-between gap-3 px-4 py-3">
                    <div class="min-w-0">
                        <p class="font-medium">{{ $row->party?->name }}@if ($d?->is_gang) <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-normal text-gray-700">{{ __('con_labour.day.gang') }}</span>@endif</p>
                        <p class="text-sm text-gray-600">
                            @if ($row->pay_basis === 'contract'){{ __('con_labour.day.measured') }}: {{ $row->work }}
                            @else{{ $d?->trade ? ConLabourSettings::tradeLabel($d->trade).' · ' : '' }}@if ($d?->is_gang || $row->headcount > 1){{ __('con_labour.people_n', ['n' => Display::number($row->headcount)]) }} · @endif{{ __('con_labour.marks.'.($row->day_portion ?: 'full')) }} · {{ __('con_labour.per_day', ['sum' => Money::show((int) $row->rate_paisa)]) }}@if ($d?->overtime_hours) · {{ __('con_labour.columns.overtime_paisa') }} {{ __('con_labour.hours_n', ['n' => Display::quantity($d->overtime_hours)]) }}@endif @endif
                        </p>
                        @if ($row->creator)<p class="text-xs text-gray-500">{{ __('con_labour.day.by', ['name' => $row->creator->name]) }}@if ($row->work && $row->pay_basis === 'day') · {{ $row->work }}@endif</p>@endif
                    </div>
                    <div class="shrink-0 text-right"><p class="font-semibold tabular-nums">{{ Money::show((int) $row->amount_paisa) }}</p>@if ($manage && $row->pay_basis === 'day')<a href="{{ route('panel.con_labour.row', $row) }}" class="btn-link !px-0 text-sm">{{ __('con_labour.buttons.change') }}</a>@endif</div>
                </li>
            @endforeach
            <li class="flex justify-between gap-3 bg-gray-50 px-4 py-3 font-semibold"><span>{{ __('con_labour.sheet.total') }} · {{ __('con_labour.people_n', ['n' => Display::number($rows->where('pay_basis', 'day')->sum('headcount'))]) }}</span><span class="tabular-nums">{{ Money::show((int) $rows->sum('amount_paisa')) }}</span></li>
        </ul>
    @endif
</x-layouts.panel>
