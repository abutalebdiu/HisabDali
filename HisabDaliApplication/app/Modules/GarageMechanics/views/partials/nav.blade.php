{{-- M84.04 The pages of mechanics beside each other. Needs $at (mechanics, rules, wages). Added by hand (batch 47). --}}
@php $tabs = ['mechanics' => 'garage_mechanics.index', 'rules' => 'garage_commission.index', 'wages' => 'garage_wages.index']; @endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('garage_mechanics.title') }}">
    @foreach ($tabs as $key => $route)<a href="{{ route('panel.'.$route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('garage_commission.nav.'.$key) }}</a>@endforeach
</nav>
@error('form')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
