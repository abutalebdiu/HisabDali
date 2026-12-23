{{-- M43.05 The pages of the claims. Needs $at (list, report, rules). Added by hand (batch 27). --}}
<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('laundry_claims.title') }}">
    @foreach (['list' => 'index', 'report' => 'report', 'rules' => 'rules'] as $key => $route)
        @continue($key === 'rules' && ! \App\Support\Access\Access::allows('service.laundry.claim.manage'))
        <a href="{{ route('panel.laundry_claims.'.$route) }}" @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-600 text-white' => $at === $key, 'border-gray-300 bg-white text-gray-800' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('laundry_claims.nav.'.$key) }}</a>
    @endforeach
</nav>
