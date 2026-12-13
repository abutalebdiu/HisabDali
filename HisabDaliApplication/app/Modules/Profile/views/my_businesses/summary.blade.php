{{--
    M01.04 সব ব্যবসা মিলিয়ে (combined summary, /account/businesses/summary). Added by hand. Read only
    (FR-M01.04-04): no add, edit or reverse. MSG-M01.04-02 at the top. One row per business: cash and
    bank, পাবো, দেবো, income, expense and profit of the period (FR-M23.03-12); "—" where the person may
    not see figures (FR-M01.04-05). The total "নিজের ব্যবসা মিলিয়ে" adds only businesses the person
    owns; someone else's business keeps its own row and is never added (BR-M01.04-02). The inter-business
    check of M13.06 under the total. Period: this month (default), this season, this fiscal year, custom.
--}}
@php
    use App\Modules\ProfitLoss\Support\ProfitFormat;
    use App\Support\Display;
    $m = fn (?int $p) => $p === null ? '—' : ProfitFormat::money($p);
    $cols = ['cash_bank', 'receivable', 'payable', 'income', 'expense', 'profit'];
    $presetOptions = [];
    foreach ($presets as $p) {
        $presetOptions[$p] = __('my_businesses.presets.'.$p);
    }
@endphp

<x-layouts.site :title="__('my_businesses.summary.title')">
    @include('site.partials.page-head', ['heading' => __('my_businesses.summary.title'), 'intro' => __('my_businesses.read_only'), 'parent' => [__('my_businesses.title'), route('account.businesses.index')]])

    <section class="mx-auto max-w-6xl px-4 py-8">
        @include('profile::partials.nav', ['active' => 'summary'])

        <form method="GET" action="{{ route('account.businesses.summary') }}" class="card mt-5 grid gap-3 sm:grid-cols-4 sm:items-end">
            <x-form.select name="period" :label="__('my_businesses.summary.period')" :value="$period['preset']" :options="$presetOptions" />
            <x-form.text type="date" name="from" :label="__('my_businesses.summary.from')" :value="$period['preset'] === 'custom' ? $period['from'] : ''" />
            <x-form.text type="date" name="to" :label="__('my_businesses.summary.to')" :value="$period['preset'] === 'custom' ? $period['to'] : ''" />
            <button type="submit" class="btn-primary h-10 justify-center">{{ __('my_businesses.summary.show') }}</button>
        </form>

        @if ($period['error'] !== null)
            <p class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ __('my_businesses.period_errors.'.$period['error'], ['years' => App\Modules\ProfitLoss\Support\ProfitSettings::get('max_years')]) }}</p>
        @else
            <p class="mt-4 text-sm text-gray-600">
                {{ __('my_businesses.presets.'.$period['preset']) }}: {{ Display::date(\Carbon\Carbon::parse($period['from'])) }} – {{ Display::date(\Carbon\Carbon::parse($period['to'])) }}
                · {{ __('my_businesses.stale', ['time' => Display::digits($asOf->format('d-m-Y H:i'))]) }}
            </p>

            @if ($rows === [])
                <p class="card mt-4 text-gray-600">{{ __('my_businesses.empty') }}</p>
            @else
                {{-- Phone: one card per business, the total first --}}
                <div class="mt-4 space-y-3 sm:hidden">
                    @if ($owner_total['businesses'] > 0)
                        <div class="card !p-4 border-emerald-200 bg-emerald-50">
                            <p class="font-semibold text-gray-900">{{ __('my_businesses.summary.owner_total') }}</p>
                            <dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-sm">
                                @foreach ($cols as $c)
                                    <dt class="text-gray-600">{{ __('my_businesses.summary.'.$c) }}</dt>
                                    <dd @class(['text-right font-medium', 'text-red-700' => $owner_total[$c] < 0])>{{ $m($owner_total[$c]) }}</dd>
                                @endforeach
                            </dl>
                        </div>
                    @endif
                    @foreach ($rows as $row)
                        <div class="card !p-4">
                            <div class="flex items-start justify-between gap-3">
                                <p class="font-semibold text-gray-900">{{ $row['business']->name }}</p>
                                <span class="whitespace-nowrap rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ $row['membership']->role ? $row['membership']->role->optionLabel() : __('my_businesses.roles.custom') }}</span>
                            </div>
                            @if ($row['figures'] === null)
                                <p class="mt-2 text-sm text-gray-500">— {{ __('my_businesses.summary.hidden') }}</p>
                            @else
                                <dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-sm">
                                    @foreach ($cols as $c)
                                        <dt class="text-gray-600">{{ __('my_businesses.summary.'.$c) }}</dt>
                                        <dd @class(['text-right', 'text-red-700' => $row['figures'][$c] < 0])>{{ $m($row['figures'][$c]) }}</dd>
                                    @endforeach
                                </dl>
                            @endif
                            @unless ($row['in_owner_total'])
                                <p class="mt-2 text-xs text-amber-800">{{ __('my_businesses.summary.other_note') }}</p>
                            @endunless
                        </div>
                    @endforeach
                </div>

                {{-- Wider screens: table --}}
                <div class="card mt-4 hidden overflow-x-auto p-0 sm:block">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>{{ __('my_businesses.business') }}</th>
                                <th>{{ __('my_businesses.role') }}</th>
                                @foreach ($cols as $c)
                                    <th class="text-right">{{ __('my_businesses.summary.'.$c) }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <td class="font-medium text-gray-900">
                                        {{ $row['business']->name }}
                                        @unless ($row['in_owner_total'])<span class="block text-xs font-normal text-amber-800">{{ __('my_businesses.summary.not_added') }}</span>@endunless
                                    </td>
                                    <td class="text-sm text-gray-700">{{ $row['membership']->role ? $row['membership']->role->optionLabel() : __('my_businesses.roles.custom') }}</td>
                                    @foreach ($cols as $c)
                                        <td @class(['text-right whitespace-nowrap text-sm', 'text-red-700' => ($row['figures'][$c] ?? 0) < 0, 'text-gray-400' => $row['figures'] === null]) @if ($row['figures'] === null) title="{{ __('my_businesses.summary.hidden') }}" @endif>{{ $m($row['figures'][$c] ?? null) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                        @if ($owner_total['businesses'] > 0)
                            <tfoot>
                                <tr class="bg-emerald-50 font-semibold">
                                    <td colspan="2">{{ __('my_businesses.summary.owner_total') }}</td>
                                    @foreach ($cols as $c)
                                        <td @class(['text-right whitespace-nowrap', 'text-red-700' => $owner_total[$c] < 0])>{{ $m($owner_total[$c]) }}</td>
                                    @endforeach
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>

                @if ($owner_total['businesses'] > 0)
                    <p class="mt-3 text-xs text-gray-600">{{ __('my_businesses.summary.owner_total_note', ['count' => Display::number($owner_total['businesses'])]) }}</p>
                    @if ($inter_business['matched'])
                        <p class="mt-1 text-xs text-emerald-700">{{ __('my_businesses.summary.inter_ok') }}</p>
                    @else
                        <p class="mt-1 text-xs text-amber-800">{{ __('my_businesses.summary.inter_diff', ['amount' => ProfitFormat::money($inter_business['difference'])]) }}</p>
                    @endif
                @endif
                <p class="mt-1 text-xs text-gray-500">{{ __('my_businesses.summary.zero_note') }}</p>

                @if ($has_more)
                    <a href="{{ request()->fullUrlWithQuery(['page' => $page + 1]) }}" class="btn-secondary mt-4 h-10">{{ __('my_businesses.summary.more') }}</a>
                @endif
            @endif
        @endif
    </section>
</x-layouts.site>
