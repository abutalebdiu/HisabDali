{{-- M27.04 Questions of farmers for the experts (/admin/farm_cases), who waits longest first. Needs $cases, $tab, $counts, $filters, $crops, $taking, $hasExpert. Added by hand (batch 25). --}}
@php use App\Support\Display; use App\Support\Site\Locations; $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '-'; @endphp
<x-layouts.admin :title="__('farm_cases.admin.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><h1 class="text-xl font-semibold">{{ __('farm_cases.admin.title') }}</h1><a href="{{ route('admin.farm_cases.settings') }}" class="btn-secondary">{{ __('farm_cases.settings.title') }}</a></div>
    @unless ($taking)<p class="mb-4 max-w-3xl rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('farm_cases.admin.'.($hasExpert ? 'off' : 'no_expert')) }}</p>@endunless
    @include('sellers::partials.status_tabs', ['route' => 'admin.farm_cases.index', 'statuses' => __('farm_cases.admin.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => $filters])
    <form method="GET" action="{{ route('admin.farm_cases.index') }}" class="mb-4 flex flex-wrap items-end gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <x-form.select name="crop" :label="__('farm_cases.facts.crop')" :options="$crops" :value="$filters['crop']" />
        <x-form.select name="district" :label="__('farm_cases.admin.district')" :options="Locations::options()" :value="$filters['district']" />
        <div><label for="q" class="label">{{ __('farm_cases.admin.number') }}</label><input type="search" id="q" name="q" value="{{ $filters['q'] }}" class="input"></div>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if (array_filter($filters) !== [])<a href="{{ route('admin.farm_cases.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>
    @if ($cases->isEmpty())
        <p class="card text-gray-600">{{ array_filter($filters) === [] ? __('farm_cases.admin.empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('farm_cases.admin.question') }}</th><th>{{ __('farm_cases.facts.place') }}</th><th>{{ __('farm_cases.admin.sent') }}</th><th>{{ __('farm_cases.admin.due') }}</th><th>{{ __('farm_cases.admin.expert') }}</th><th>{{ __('farm_cases.admin.state') }}</th></tr></thead>
                <tbody>
                    @foreach ($cases as $case)
                        <tr @class(['bg-rose-50' => $case->isLate()])>
                            <td><a href="{{ route('admin.farm_cases.show', $case) }}" class="font-medium text-indigo-700 hover:underline">{{ $case->crop?->label() }}</a><span class="block text-xs text-gray-500"><span class="font-mono">{{ $case->number }}</span> · {{ $case->business?->name }}@if ($case->photos_count > 0) · {{ __('farm_cases.admin.pictures', ['count' => Display::number($case->photos_count)]) }}@endif</span></td>
                            <td>{{ $case->placeLabel() }}</td>
                            <td class="whitespace-nowrap">{{ $time($case->sent_at) }}</td>
                            <td class="whitespace-nowrap">{{ $time($case->due_at) }}@if ($case->isLate())<span class="block text-xs font-semibold text-rose-700">{{ __('farm_cases.admin.late') }}</span>@endif</td>
                            <td>{{ $case->expert?->name ?? '-' }}</td>
                            <td>@include('farm_cases::partials.state')@if ($case->helped)<span class="block text-xs text-gray-600">{{ __('farm_cases.admin.helped', ['word' => __('farm_cases.helped.'.$case->helped)]) }}</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $cases->links() }}</div>
    @endif
</x-layouts.admin>
