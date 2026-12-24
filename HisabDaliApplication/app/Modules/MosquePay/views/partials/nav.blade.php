{{-- M48.03 The pages of the pay. Needs $at (index, sheet, pay, payments, report). Added by hand (batch 30). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter(['index' => 'panel.mosque_pay.index', 'sheet' => 'panel.mosque_pay.sheet', 'pay' => Access::allows('community.mosque.pay.manage') ? 'panel.mosque_pay.pay' : null, 'payments' => 'panel.mosque_pay.payments', 'report' => 'panel.mosque_pay.report']);
@endphp
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('mosque_pay.title') }}">
    @foreach ($links as $key => $to)<a href="{{ route($to) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('mosque_pay.nav.'.$key) }}</a>@endforeach
</nav>
@foreach (['form', 'reason'] as $f)@error($f)<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
