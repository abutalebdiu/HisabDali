{{-- M74.04 The pages of the pay. Needs $at (index, month, give, payments, rates, report). Added by hand (batch 44). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter(['index' => 'index', 'month' => 'month', 'give' => Access::allows('education.coaching.pay.manage') ? 'give' : null, 'payments' => 'payments', 'rates' => 'rates.index', 'report' => 'report']);
@endphp
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('edu_pay.title') }}">
    @foreach ($links as $key => $to)<a href="{{ route('panel.coaching_pay.'.$to) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('edu_pay.nav.'.$key) }}</a>@endforeach
</nav>
@foreach (['form', 'reason'] as $f)@error($f)<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
