{{--
    M24.11 Fee overview (/admin/billing). Added by hand: what needs a look
    today, money in and unpaid, businesses by status and plan, and the owners
    with overdue invoices.
--}}
@php
    use App\Modules\Billing\Models\BusinessSubscription;
    use App\Modules\Billing\Support\FeeSettings;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;

    $n = fn (int $value) => Display::number((string) $value);
    $cards = [
        ['received', Money::show($received_paisa), null, route('admin.platform_invoices.index', ['show' => 'paid'])],
        ['open', Money::show($open['paisa']), $open['count'], route('admin.platform_invoices.index')],
        ['overdue', Money::show($overdue['paisa']), $overdue['count'], route('admin.platform_invoices.index', ['show' => 'overdue'])],
        ['monthly', Money::show($monthly_paisa), null, route('admin.billing_plans.index')],
    ];
@endphp

<x-layouts.admin :title="__('billing.overview.title')">
    @include('billing::partials.nav', ['active' => 'overview'])
    <h1 class="text-xl sm:text-2xl font-semibold mb-4">{{ __('billing.overview.title') }}</h1>

    @unless ($enabled)
        <p class="mb-4 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('business_subscriptions.billing_off') }}</p>
    @endunless

    <div class="mb-4 flex flex-wrap gap-2 text-sm">
        <a href="{{ route('admin.invoice_payments.index') }}" @class(['rounded-full px-3 py-1 ring-1 ring-inset', 'bg-amber-50 text-amber-900 ring-amber-200' => $payments_waiting > 0, 'bg-white text-gray-600 ring-gray-200' => $payments_waiting === 0])>{{ __('billing.overview.payments_waiting', ['count' => $n($payments_waiting)]) }}</a>
        <a href="{{ route('admin.business_subscriptions.index', ['within' => 7]) }}" class="rounded-full bg-white px-3 py-1 text-gray-600 ring-1 ring-inset ring-gray-200">{{ __('billing.overview.trials_ending', ['count' => $n($trials_ending)]) }}</a>
    </div>

    <dl class="grid gap-3 grid-cols-2 lg:grid-cols-4 mb-4">
        @foreach ($cards as [$key, $value, $count, $url])
            <a href="{{ $url }}" class="card !p-4 block hover:bg-gray-50">
                <dt class="text-xs text-gray-500">{{ __('billing.overview.'.$key) }}</dt>
                <dd @class(['mt-1 text-lg font-bold', 'text-red-700' => $key === 'overdue' && $count > 0, 'text-gray-900' => $key !== 'overdue' || $count === 0])>{{ $value }}</dd>
                @if ($count !== null)<dd class="text-xs text-gray-500">{{ __('billing.overview.invoices', ['count' => $n($count)]) }}</dd>@endif
            </a>
        @endforeach
    </dl>

    {{-- M80.11 (batch 20): money of ads, apart from the fees of businesses. --}}
    @include('ad_boosts::partials.overview', ['ads' => $ads])
    @include('ad_packages::partials.overview', ['sums' => $adPackages])
    @include('service_members::partials.overview', ['sums' => $members])

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="card h-fit">
            <h2 class="font-semibold mb-2">{{ __('billing.overview.by_status') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach (BusinessSubscription::STATUSES as $status)
                    <li><a href="{{ route('admin.business_subscriptions.index', ['status' => $status]) }}" class="flex justify-between py-1.5 hover:text-indigo-700"><span>{{ __('business_subscriptions.options.status.'.$status) }}</span><span class="font-medium">{{ $n($statuses[$status] ?? 0) }}</span></a></li>
                @endforeach
            </ul>
        </section>

        <section class="card h-fit">
            <h2 class="font-semibold mb-2">{{ __('billing.overview.by_plan') }}</h2>
            @if ($by_plan === [])
                <p class="text-sm text-gray-500">{{ __('billing.overview.no_active') }}</p>
            @else
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($by_plan as $key => $count)
                        <li class="flex justify-between py-1.5"><span>{{ FeeSettings::planName($key) }}</span><span class="font-medium">{{ $n($count) }}</span></li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="card h-fit">
            <h2 class="font-semibold mb-2">{{ __('billing.overview.owing') }}</h2>
            @if ($owing === [])
                <p class="text-sm text-gray-500">{{ __('billing.overview.nobody_owes') }}</p>
            @else
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($owing as $row)
                        <li class="py-1.5">
                            <a href="{{ route('admin.platform_invoices.index', ['owner' => $row['owner_id'], 'show' => 'overdue']) }}" class="flex justify-between gap-2 hover:text-indigo-700">
                                <span class="min-w-0 truncate">{{ $row['name'] }}<span class="block text-xs text-gray-500">{{ __('billing.overview.owing_line', ['count' => $n($row['count']), 'date' => Display::date(new \DateTimeImmutable($row['oldest']))]) }}</span></span>
                                <span class="font-medium whitespace-nowrap">{{ Money::show($row['paisa']) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-layouts.admin>
