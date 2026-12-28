{{-- M65.03 The pages of the commission beside each other. Needs $at (report, rates, received). Added by hand (batch 39). --}}
@php $tabs = array_filter(['report' => 'mfs_commissions.index', 'rates' => 'mfs_commission_rates.index', 'received' => \App\Support\Access\Access::allows('commerce.mfs_agent.commission.manage') ? 'mfs_commissions.create' : null]); @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('mfs_commissions.title') }}">
    @foreach ($tabs as $key => $route)<a href="{{ route('panel.'.$route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('mfs_commissions.nav.'.$key) }}</a>@endforeach
</nav>
@error('form')<p class="alert-error max-w-3xl" role="alert">{{ $message }}</p>@enderror
