{{-- M77.02 The pages of the bills. Needs $at. Added by hand (batch 45). --}}
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('diag_bills.title') }}">
    @foreach (['index' => null, 'owed' => null, 'settings' => 'health.diagnostic.bill.manage'] as $key => $needs)@continue($needs !== null && ! \App\Support\Access\Access::allows($needs))<a href="{{ route('panel.diag_bills.'.$key) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => ($at ?? '') === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => ($at ?? '') !== $key]) @if (($at ?? '') === $key) aria-current="page" @endif>{{ __('diag_bills.nav.'.$key) }}</a>@endforeach
</nav>
@if ($errors->any())<div class="alert-error mb-3 max-w-3xl" role="alert">@foreach (array_unique($errors->all()) as $words)<p>{{ $words }}</p>@endforeach</div>@endif
