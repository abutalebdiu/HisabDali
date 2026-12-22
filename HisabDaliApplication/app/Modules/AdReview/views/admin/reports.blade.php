{{-- M80.08 Reported ads (/admin/ad_reports), one row for each. Needs $rows, $ads (by number), $tab, $counts, $late. Added by hand (batch 20). --}}
@php
    use App\Modules\AdReview\Support\AdReviews; use App\Modules\Classifieds\Support\AdSettings; use App\Support\Display; use Illuminate\Support\Carbon;
    $locale = app()->getLocale() === 'en' ? 'en' : 'bn'; $names = fn (?string $keys, string $of) => collect(explode(',', (string) $keys))->filter()->map(fn ($k) => __('ad_review.report.'.$of.'.'.$k))->join(', ');
@endphp
<x-layouts.admin :title="__('ad_review.desk.title')">
    @include('classifieds::partials.admin_nav', ['active' => 'reports'])
    <h1 class="text-xl font-semibold">{{ __('ad_review.desk.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('ad_review.desk.intro', ['hours' => Display::number((int) AdSettings::get('report_hours')), 'people' => Display::number((int) AdSettings::get('report_hide'))]) }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'admin.ad_reports.index', 'statuses' => __('ad_review.desk.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => []])
    @if ($rows->isEmpty())
        <p class="card text-gray-600">{{ __('ad_review.desk.empty') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('ad_review.desk.ad') }}</th><th>{{ __('classifieds.admin.poster') }}</th><th>{{ __('ad_review.desk.people') }}</th><th>{{ __('ad_review.desk.why') }}</th><th>{{ __('ad_review.desk.first') }}</th>@if ($tab === 'closed')<th>{{ __('ad_review.desk.last') }}</th><th>{{ __('ad_review.desk.result') }}</th>@endif</tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        @php $ad = $ads->get($row->ad_number); $isLate = $tab === 'open' && $late($row->first_at); @endphp
                        <tr>
                            <td><a href="{{ route('admin.ad_reports.show', $row->ad_number) }}" class="font-mono text-indigo-700 hover:underline">{{ $row->ad_number }}</a>@if ($ad)<span class="block max-w-xs break-words text-sm">{{ $ad->title }}</span>@endif @if ($ad?->held_at)<span class="block text-xs font-semibold text-red-700">{{ __('ad_review.desk.hidden') }}</span>@endif</td>
                            <td>{{ $ad?->user?->name ?? '—' }}</td>
                            <td>{{ Display::number($row->people) }}</td>
                            <td class="max-w-xs">{{ $names($row->reasons, 'reasons') }}</td>
                            <td class="whitespace-nowrap">{{ AdReviews::day(Carbon::parse($row->first_at), $locale) }}@if ($tab === 'open')<span class="block text-xs {{ $isLate ? 'font-semibold text-red-700' : 'text-gray-500' }}">{{ AdReviews::waited(Carbon::parse($row->first_at)) }}@if ($isLate) · {{ __('ad_review.admin.late') }}@endif</span>@endif</td>
                            @if ($tab === 'closed')<td class="whitespace-nowrap">{{ AdReviews::day(Carbon::parse($row->last_at), $locale) }}</td><td>{{ $names($row->results, 'results') }}</td>@endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.admin>
