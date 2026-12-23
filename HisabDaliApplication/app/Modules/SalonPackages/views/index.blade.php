{{-- M42.03 Packages sold (/panel/salon_packages): what is owed in services, and each package with what is left. Needs $rows, $show, $filters, $words, $owed, $books, $over, $offers. Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('salon_packages.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('salon_packages.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('salon_packages.intro') }}</p></div>
        @if ($offers)@allowed('service.salon.package.sell')<a href="{{ route('panel.salon_packages.sell') }}" class="btn-primary">{{ __('salon_packages.sell') }}</a>@endallowed @endif
    </div>
    @include('salon_packages::partials.nav', ['at' => 'packages'])

    @unless ($offers)
        <div class="card mb-4"><p class="text-gray-600">{{ __('salon_packages.no_offers') }}</p>
            @allowed('service.salon.package.manage')<a href="{{ route('panel.salon_plans.index') }}" class="btn-primary mt-3 inline-block">{{ __('salon_packages.make_offer') }}</a>@endallowed
        </div>
    @endunless

    <div class="card mb-4">
        <p class="text-sm text-gray-600">{{ __('salon_packages.owed.title') }}</p>
        <p class="text-xl font-semibold tabular-nums">{{ Money::show($owed) }}</p>
        <p class="text-xs text-gray-600">{{ __('salon_packages.owed.help') }}</p>
        @if ($owed !== $books)<p class="mt-1 text-sm text-amber-800" role="alert">{{ __('salon_packages.owed.differs', ['sum' => Money::signed($books)]) }}</p>@endif
    </div>
    @if ($over > 0)<p class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('salon_packages.over_note', ['n' => Display::number($over)]) }}</p>@endif

    <form method="GET" action="{{ route('panel.salon_packages.index') }}" class="mb-3 flex gap-2" role="search">
        <input type="hidden" name="show" value="{{ $show }}">
        <input type="search" name="q" value="{{ $words }}" maxlength="60" class="input sm:max-w-xs" placeholder="{{ __('salon_packages.search') }}" aria-label="{{ __('salon_packages.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>
    <nav class="mb-3 flex flex-wrap gap-2 text-sm">
        @foreach ($filters as $key)
            <a href="{{ route('panel.salon_packages.index', array_filter(['show' => $key, 'q' => $words])) }}" @if ($show === $key) aria-current="page" @endif @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $show === $key, 'border-gray-200 bg-white text-gray-700' => $show !== $key])>{{ __('salon_packages.filters.'.$key) }}</a>
        @endforeach
    </nav>

    @if ($rows->isEmpty())<p class="card text-gray-600">{{ __('salon_packages.none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 p-0">
            @foreach ($rows as $package)
                <li><a href="{{ route('panel.salon_packages.show', $package) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="font-medium">{{ $package->party->name }}</span><span class="block text-sm text-gray-700">{{ $package->label() }}</span>
                        <span class="block text-xs text-gray-600">@foreach ($package->lines as $line){{ $line->service->label() }}: {{ __('salon_packages.left', ['left' => Display::number($line->left()), 'uses' => Display::number($line->uses)]) }}@if (! $loop->last), @endif @endforeach</span></span>
                    <span class="shrink-0 text-right text-sm"><span class="block tabular-nums">{{ Money::show($package->leftPaisa()) }}</span><span class="block text-xs text-gray-600">{{ $package->ends_on === null ? __('salon_packages.no_end') : __('salon_packages.cards.till', ['date' => Display::date($package->ends_on)]) }}</span>
                        @if ($show === 'closed')<span class="block text-xs text-gray-600">{{ $package->stateLabel() }}</span>@endif</span>
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
