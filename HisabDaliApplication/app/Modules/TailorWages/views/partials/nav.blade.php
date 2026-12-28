{{-- M62.04 The pages of the wages beside each other. Needs $at (index, reckon, pay, rates, report). Added by hand (batch 38). --}}
@php
    use App\Support\Access\Access;
    $may = Access::allows('commerce.tailoring.wage.manage');
    $hrOn = \App\Modules\TailorWages\Support\WagePeople::hrOn(\App\Support\Access\CurrentBusiness::get());
    $tabs = array_filter(['index' => 'tailor_wages.index', 'reckon' => $may && $hrOn ? 'tailor_wages.reckon' : null, 'pay' => $may ? 'tailor_wages.pay' : null, 'rates' => 'tailor_wage_rates.index', 'report' => 'tailor_wages.report']);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('tailor_wages.title') }}">
    @foreach ($tabs as $key => $route)<a href="{{ route('panel.'.$route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('tailor_wages.nav.'.$key) }}</a>@endforeach
</nav>
@includeWhen(! $hrOn, 'tailor_wages::partials.hr_needed')
@foreach (['form', 'reason'] as $f)@error($f)<p class="alert-error max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
