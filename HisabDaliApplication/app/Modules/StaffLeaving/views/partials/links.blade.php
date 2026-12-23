{{-- M79.11 Links between settlements, certificates and the rules. Needs $at. Added by hand (batch 26). --}}
@php $links = array_filter(['staff_leaving.title' => 'panel.staff_leaving.index', 'staff_certificates.title' => 'panel.staff_certificates.index', 'staff_leaving.settings.title' => \App\Support\Access\Access::allows('core.business.settings.update') ? 'panel.staff_leaving.settings' : null]); @endphp
<nav class="mb-4 flex flex-wrap gap-x-4 gap-y-1 text-sm" aria-label="{{ __('staff_leaving.title') }}">
    @foreach ($links as $word => $route)<a href="{{ route($route) }}" @if ($word === $at) aria-current="page" @endif @class(['underline-offset-4 hover:underline', 'font-semibold text-emerald-800' => $word === $at, 'text-gray-600' => $word !== $at])>{{ __($word) }}</a>@endforeach
</nav>
