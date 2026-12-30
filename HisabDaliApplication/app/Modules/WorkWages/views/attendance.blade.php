{{-- M70.03, M71.03, M72.03 "হাজিরা": the day (?day=…) or the month (?month=…) of the staff as HR has it, and for which order somebody worked. Needs what WorkAttendanceController::index gives. Added by hand (batch 42). --}}
@php
    use App\Modules\Hr\Models\HrAttendance; use App\Support\Display; use Illuminate\Support\Carbon;
    $date = Carbon::parse($day); $go = fn (string $d) => route($base.'attendance', ['day' => $d]); $season = $trade === 'brick';
    $came = $month !== null ? collect() : $staff->filter(fn ($e) => in_array($days[(string) $e->id][$day]['mark'] ?? null, HrAttendance::CAME, true));
@endphp
<x-layouts.panel :title="__('work_wages.attendance.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('work_wages.attendance.title') }}</h1>
    @if ($hrOn)<p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('work_wages.attendance.help') }}@if ($mayHr) <a href="{{ route('panel.hr_attendance.index', ['day' => $day]) }}" class="underline">{{ __('work_wages.attendance.hr_page') }}</a>@endif</p>@endif
    @include('work_wages::partials.nav', ['at' => 'attendance'])
    @foreach (['day', 'reason', 'marks', 'marks.*', 'order', 'orders.*', 'work_day'] as $f)@error($f)<p class="alert-error max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($hrOn)
        <div class="mb-4 flex max-w-3xl flex-wrap items-end gap-3">
            <form method="GET" action="{{ route($base.'attendance') }}" class="flex flex-wrap items-end gap-2"><a href="{{ $go($date->copy()->subDay()->toDateString()) }}" class="btn-secondary" aria-label="{{ __('hr_attendance.day_before') }}">←</a><div><label for="a_day" class="label">{{ __('work_wages.attendance.day') }}</label><input type="date" id="a_day" name="day" value="{{ $day }}" max="{{ $today }}" class="input"></div>@if ($day < $today)<a href="{{ $go($date->copy()->addDay()->toDateString()) }}" class="btn-secondary" aria-label="{{ __('hr_attendance.day_after') }}">→</a>@endif<button type="submit" class="btn-secondary">{{ __('work_wages.buttons.show') }}</button></form>
            <form method="GET" action="{{ route($base.'attendance') }}" class="flex flex-wrap items-end gap-2"><div><label for="a_month" class="label">{{ __('work_wages.attendance.month') }}</label><input type="month" id="a_month" name="month" value="{{ $month ?? substr($day, 0, 7) }}" max="{{ substr($today, 0, 7) }}" class="input"></div><button type="submit" class="btn-secondary">{{ __('work_wages.buttons.show') }}</button></form>
        </div>
        @if ($staff->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('work_wages.attendance.none') }}</p>
        @elseif ($month !== null)
            <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($staff as $e) @php $c = $counts[(string) $e->id] ?? null; $paid = ($written[(string) $e->party_id] ?? collect())->filter->isReckoned()->count(); @endphp
                <li class="flex justify-between gap-3 px-4 py-2.5"><span class="min-w-0"><span class="font-medium">{{ $e->displayName() }}</span>@if ($paid > 0)<span class="block text-gray-600">{{ __('work_wages.attendance.days_paid', ['n' => Display::number($paid)]) }}</span>@endif</span>
                    <span class="shrink-0 text-right">{{ __('work_wages.attendance.sum', ['full' => Display::number(($c['present'] ?? 0) + ($c['late'] ?? 0)), 'half' => Display::number($c['half'] ?? 0)]) }}<span class="block text-gray-600">{{ __('hr_attendance.marks.absent') }} {{ Display::number($c['absent'] ?? 0) }} · {{ __('hr_attendance.marks.leave') }} {{ Display::number($c['leave'] ?? 0) }} · {{ __('work_wages.attendance.not_yet') }} {{ Display::number($c['not_marked'] ?? 0) }}</span></span></li>
            @endforeach</ul>
        @else
            <form method="POST" action="{{ route($base.'attendance.mark') }}" class="mb-4 max-w-3xl" novalidate>@csrf <input type="hidden" name="day" value="{{ $day }}">
                <ul class="card divide-y divide-gray-100 !p-0">@foreach ($staff as $e) @php $id = (string) $e->id; $d = $days[$id][$day] ?? null; $mark = $d['mark'] ?? null; $start = $mark === 'holiday' ? 'off' : $mark; $e_paid = ($written[(string) $e->party_id] ?? null)?->isReckoned(); @endphp
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3"><span class="min-w-0 flex-1 basis-40 font-medium">{{ $e->displayName() }}@if ($e_paid)<span class="block text-xs font-normal text-gray-500">{{ __('work_wages.reckoned') }}</span>@endif</span>
                        @if ($mayMark && $d !== null && $d['from'] !== 'labour')<span class="flex flex-wrap gap-1.5 text-sm">@foreach (HrAttendance::MARKS as $m)<label class="flex min-h-10 items-center gap-1 rounded-full border border-gray-300 px-2.5"><input type="radio" name="marks[{{ $id }}]" value="{{ $m }}" class="h-4 w-4 text-emerald-600" @checked(old('marks.'.$id, $start) === $m)> {{ __('hr_attendance.marks.'.$m) }}</label>@endforeach</span>
                        @else<span class="text-sm text-gray-700">{{ __('hr_attendance.marks.'.($mark ?? 'not_marked')) }}</span>@endif</li>
                @endforeach</ul>
                @if ($mayMark)<div class="mt-2 flex flex-wrap items-end gap-2">@if ($day < $today)<div class="min-w-0 flex-1"><x-form.text name="reason" :label="__('work_wages.attendance.reason')" maxlength="250" /></div>@endif<button type="submit" class="btn-primary">{{ __('work_wages.attendance.save') }}</button></div>
                @else<p class="help">{{ __('work_wages.attendance.read_only') }}</p>@endif
            </form>
            @if ($mayOrder && $orders !== [] && $came->isNotEmpty())
                <form method="POST" action="{{ route($base.'attendance.order') }}" class="card max-w-3xl space-y-3" novalidate>@csrf <input type="hidden" name="work_day" value="{{ $day }}">
                    <h2 class="font-semibold">{{ $season ? __('work_wages.attendance.which_season') : \App\Modules\WorkWages\Support\Trades::words('attendance.which_order', $trade) }}</h2><p class="help">{{ __('work_wages.attendance.order_help') }}</p>
                    @foreach ($came as $e) @php $w = $written[(string) $e->party_id] ?? null; $all = $orders + ($w?->operation ? [(string) $w->operation_id => $w->operation->optionLabel()] : []); @endphp
                        @if ($w?->isReckoned())<p class="text-sm">{{ $e->displayName() }}: {{ $w->operation ? $w->operation->optionLabel() : __('work_wages.attendance.no_order') }} <span class="text-gray-500">({{ __('work_wages.reckoned') }})</span></p>
                        @else<x-form.select :name="'orders['.$e->party_id.']'" :label="$e->displayName()" :options="$all" :value="$w?->operation_id" />@endif
                    @endforeach
                    <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button>
                </form>
            @endif
        @endif
    @endif
</x-layouts.panel>
