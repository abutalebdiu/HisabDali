{{-- M81.11 Job cards of a provider (/panel/service_jobs). Needs $jobs, $results, $shares, $state, $q. Added by hand (batch 23). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceBooks\Models\JobBook; use App\Support\Access\CurrentBusiness; use App\Support\Display; @endphp
<x-layouts.panel :title="__('service_books.cards.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('service_books.cards.title') }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ __('service_books.cards.intro') }}</p>
    @include('service_books::partials.nav', ['at' => 'jobs'])
    <form method="GET" action="{{ route('panel.service_jobs.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <x-form.text name="q" :label="__('service_books.cards.search')" :value="$q" maxlength="60" />
        <x-form.select name="state" :label="__('service_books.cards.state')" :value="$state ?? ''" :options="['' => __('service_books.cards.all')] + collect(JobBook::STATES)->mapWithKeys(fn ($s) => [$s => __('service_books.states.'.$s)])->all()" />
        <button type="submit" class="btn-secondary h-11">{{ __('service_books.cards.show') }}</button>
    </form>
    @if ($jobs->isEmpty())
        <p class="card text-sm text-gray-600">{{ __('service_books.cards.'.($q || $state ? 'none_found' : 'none')) }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($jobs as $job)
                @php $r = $results[(string) $job->operation_id] ?? null; $share = $shares[(string) $job->service_booking_id] ?? 0; $here = (string) $job->booking->business_id === (string) CurrentBusiness::id(); @endphp
                <li class="card text-sm">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <span class="min-w-0">
                            <a href="{{ route('panel.service_bookings.show', $job->booking->number) }}#books" class="btn-link !px-0 font-medium">{{ W::what($job->booking) }}</a>
                            <span class="block text-gray-600">{{ $here ? W::day($job->booking->day) : Display::date($job->operation->starts_on) }}@if ($here && $job->booking->contactOpen() && $job->booking->buyer_name !== '') · {{ $job->booking->buyer_name }}@endif</span>
                            <span class="block font-mono text-xs text-gray-500">{{ $job->operation->code }} · {{ $job->booking->number }}</span>
                        </span>
                        <span @class(['rounded-full px-3 py-1 text-xs font-semibold', 'bg-emerald-100 text-emerald-800' => $job->state === 'completed', 'bg-amber-100 text-amber-900' => $job->state === 'active', 'bg-gray-100 text-gray-700' => ! in_array($job->state, ['completed', 'active'], true)])>{{ __('service_books.states.'.$job->state) }}</span>
                    </div>
                    @if ($r || $share > 0)<div class="mt-2">@include('service_books::partials.result', ['r' => $r, 'share' => $share])</div>@endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $jobs->links() }}</div>
    @endif
</x-layouts.panel>
