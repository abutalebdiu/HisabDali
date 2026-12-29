{{-- M67.05 The pages of the wages beside each other. Needs $at (index, reckon, pay, rates, report). Added by hand (batch 40). --}}
@php
    use App\Support\Access\Access;
    $may = Access::allows('commerce.bakery.wage.manage');
    $hrOn = \App\Modules\BakerWages\Support\Makers::hrOn(\App\Support\Access\CurrentBusiness::get());
    $tabs = array_filter(['index' => 'baker_wages.index', 'reckon' => $may && $hrOn ? 'baker_wages.reckon' : null, 'pay' => $may ? 'baker_wages.pay' : null, 'rates' => 'baker_wage_rates.index', 'report' => 'baker_wages.report']);
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('baker_wages.title') }}">
    @foreach ($tabs as $key => $route)<a href="{{ route('panel.'.$route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('baker_wages.nav.'.$key) }}</a>@endforeach
</nav>
@includeWhen(! $hrOn, 'baker_wages::partials.hr_needed')
@foreach (['form', 'reason'] as $f)@error($f)<p class="alert-error max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
