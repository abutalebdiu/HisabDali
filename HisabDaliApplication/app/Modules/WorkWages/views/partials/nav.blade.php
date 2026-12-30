{{-- M70.03, M71.03, M72.03 The pages of the wages beside each other. Needs $at (index, work, attendance, reckon, pay, rates, report), $trade, $base, $manage, $money, $hrOn. Added by hand (batch 42). --}}
@php
    use App\Support\Access\Access;
    $may = $manage && ($hrOn || \App\Modules\WorkWages\Support\Trades::hasContractors($trade));
    $tabs = array_filter(['index' => $money ? 'index' : null, 'work' => 'work', 'attendance' => $hrOn && ($money || Access::allows('hr.attendance.view')) ? 'attendance' : null, 'reckon' => $may ? 'reckon' : null, 'pay' => $manage ? 'pay' : null, 'rates' => $money ? 'rates.index' : null, 'report' => $money ? 'report' : null]);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('work_wages.titles.'.$trade) }}">
    @foreach ($tabs as $key => $route)<a href="{{ route($base.$route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('work_wages.nav.'.$key) }}</a>@endforeach
</nav>
@includeWhen(! $hrOn, 'work_wages::partials.hr_needed')
@foreach (['form', 'reason'] as $f)@error($f)<p class="alert-error max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
