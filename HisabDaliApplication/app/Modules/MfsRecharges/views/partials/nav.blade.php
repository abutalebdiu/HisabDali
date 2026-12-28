{{-- M65.04 The pages of recharge beside each other. Needs $at (index, loads, report). Added by hand (batch 39). --}}
@php $tabs = array_filter(['index' => 'index', 'loads' => 'loads', 'report' => \App\Support\Access\Access::allows('commerce.mfs_agent.float.view') ? 'report' : null]); if (! \App\Support\Access\Access::allows('commerce.mfs_agent.entry.create')) { $tabs = ['report' => 'report']; } @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('mfs_recharges.title') }}">
    @foreach ($tabs as $key => $route)<a href="{{ route('panel.mfs_recharges.'.$route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('mfs_recharges.nav.'.$key) }}</a>@endforeach
</nav>
@error('form')<p class="alert-error max-w-3xl" role="alert">{{ $message }}</p>@enderror
