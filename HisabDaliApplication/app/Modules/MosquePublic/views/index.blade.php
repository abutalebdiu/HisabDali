{{-- M48.06 The months and how far each is. Needs $months, $drafts, $published, $stale, $may, $code, $open, $module. Added by hand (batch 30). --}}
@php use App\Modules\MosquePublic\Support\Months; $running = Months::current(); @endphp
<x-layouts.panel :title="__('mosque_public.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('mosque_public.title') }}</h1>
    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('mosque_public.intro') }}</p>
    @include('mosque_public::partials.qr')
    <ul class="card divide-y divide-gray-100 !p-0">
        @foreach ($months as $ym)
            @php $draft = $drafts[$ym] ?? null; $shown = $published[$ym] ?? null; $old = $shown !== null && in_array((string) $shown->getKey(), $stale, true); @endphp
            <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                <div><a href="{{ route('panel.mosque_public.month', $ym) }}" class="text-lg font-semibold text-emerald-800">{{ Months::label($ym) }}</a>
                    <p class="text-sm text-gray-600">
                        @if ($shown)<span class="text-emerald-800">{{ $shown->stateLabel() }}</span>@endif
                        @if ($shown && $draft) · @endif
                        @if ($draft)<span class="text-amber-800">{{ $draft->stateLabel() }}</span>@endif
                        @if (! $shown && ! $draft){{ __($ym === $running ? 'mosque_public.month_running' : 'mosque_public.states.none', ['date' => Months::lastDay($ym)]) }}@endif
                    </p>
                    @if ($old)<p class="text-sm font-medium text-red-700">{{ __('mosque_public.stale') }}</p>@endif</div>
                <div class="flex flex-wrap gap-2">
                    @if ($draft)<a href="{{ route('panel.mosque_public.show', $draft) }}" class="btn-primary">{{ $draft->stateLabel() }}: {{ __('mosque_public.open') }}</a>@elseif ($shown)<a href="{{ route('panel.mosque_public.show', $shown) }}" class="btn-secondary">{{ __('mosque_public.open') }}</a>@endif
                    @if ($may && ! $draft && (! $shown || $old))<a href="{{ route('panel.mosque_public.month', $ym) }}" class="{{ $ym === $running ? 'btn-secondary' : 'btn-primary' }}">{{ __($shown ? 'mosque_public.make_again' : 'mosque_public.make') }}</a>@endif
                </div>
            </li>
        @endforeach
    </ul>
</x-layouts.panel>
