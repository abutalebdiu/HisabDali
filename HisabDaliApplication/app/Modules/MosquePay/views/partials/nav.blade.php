{{-- M48.03 The pages of the pay. Needs $at (index, sheet, pay, payments, report). Added by hand (batch 30). --}}
@php
    use App\Modules\MosquePay\Support\PayHouses;
    $links = array_filter(['index' => 'index', 'sheet' => 'sheet', 'pay' => PayHouses::allows('manage') ? 'pay' : null, 'payments' => 'payments', 'report' => 'report']);
@endphp
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ PayHouses::say('title') }}">
    @foreach ($links as $key => $to)<a href="{{ PayHouses::route($to) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ PayHouses::say('nav.'.$key) }}</a>@endforeach
</nav>
@foreach (['form', 'reason'] as $f)@error($f)<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
