{{-- M73.02, M74.02 The pages of the fees. Needs $at, $to, $may. Added by hand (batch 43). --}}
@php $links = ['index' => 'fees.index', 'dues' => 'fees.dues', 'receipts' => 'fees.receipts', 'ahead' => 'fees.ahead'] + ($may['manage'] ? ['month' => 'fees.month', 'ask' => 'fees.ask', 'heads' => 'fee_heads.index', 'settings' => 'fees.settings'] : []); @endphp
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('edu_fees.title') }}">
    @foreach ($links as $key => $page)<a href="{{ $to($page) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('edu_fees.nav.'.$key) }}</a>@endforeach
</nav>
@if ($errors->any())<div class="alert-error mb-3 max-w-3xl" role="alert">@foreach (array_unique($errors->all()) as $words)<p>{{ $words }}</p>@endforeach</div>@endif
