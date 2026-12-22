{{-- M24.05 One licence to check (/admin/seller-licences/{id}). Added by hand (batch 10). --}}
@php
    use App\Support\Access\Access;
    use App\Support\Display;

    $canDecide = Access::allows('admin.seller.approve');
    $daysLeft = $licence->daysLeft();
@endphp

<x-layouts.admin :title="$licence->typeLabel()">
    <a href="{{ route('admin.seller_licences.index', ['status' => $licence->status]) }}" class="btn-link !px-0 !text-indigo-700">← {{ __('seller_licences.review.list_title') }}</a>
    <div class="mt-2 mb-4 flex flex-wrap items-center gap-3">
        <h1 class="text-xl font-semibold">{{ $licence->typeLabel() }}</h1>
        @include('sellers::partials.status', ['status' => $licence->status, 'label' => $licence->statusLabel()])
    </div>

    @if ($usedElsewhere)
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('seller_licences.review.used_elsewhere') }}</p>
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">
                <dt class="text-gray-500">{{ __('sellers.fields.business_id') }}</dt>
                <dd>
                    @if ($profile)
                        <a href="{{ route('admin.sellers.show', $profile) }}" class="text-indigo-700 hover:underline">{{ $licence->business?->name ?? '—' }}</a> ({{ $profile->statusLabel() }})
                    @else
                        {{ $licence->business?->name ?? '—' }}
                    @endif
                </dd>
                <dt class="text-gray-500">{{ __('sellers.fields.owner') }}</dt><dd>{{ $licence->business?->owner?->name ?? '—' }}</dd>
                <dt class="text-gray-500">{{ __('seller_licences.fields.outlet_id') }}</dt><dd>{{ $licence->premisesLabel() }}</dd>
                <dt class="text-gray-500">{{ __('seller_licences.fields.trade_scale') }}</dt><dd>{{ __('seller_licences.options.trade_scale.'.$licence->trade_scale) }}</dd>
                <dt class="text-gray-500">{{ __('seller_licences.fields.number') }}</dt><dd>{{ $canDecide ? Display::digits((string) $licence->number) : $licence->maskedNumber() }}</dd>
                <dt class="text-gray-500">{{ __('seller_licences.fields.issuer') }}</dt><dd>{{ $licence->issuer }}</dd>
                <dt class="text-gray-500">{{ __('seller_licences.fields.issued_on') }}</dt><dd>{{ Display::date($licence->issued_on) }}</dd>
                <dt class="text-gray-500">{{ __('seller_licences.fields.expires_on') }}</dt>
                <dd>{{ Display::date($licence->expires_on) }} <span class="text-gray-500">({{ $daysLeft < 0 ? __('seller_licences.over') : __('seller_licences.days_left', ['days' => Display::number($daysLeft)]) }})</span></dd>
                @if ($licence->renews)
                    <dt class="text-gray-500">{{ __('seller_licences.renews_line') }}</dt>
                    <dd><a href="{{ route('admin.seller_licences.show', $licence->renews) }}" class="text-indigo-700 hover:underline">{{ $licence->renews->maskedNumber() }} · {{ Display::date($licence->renews->expires_on) }}</a></dd>
                @endif
                <dt class="text-gray-500">{{ __('seller_licences.fields.paper') }}</dt>
                <dd>
                    @if ($licence->document === null || $licence->document->isPurged())
                        <span class="text-amber-700">{{ __('sellers.center.not_given') }}</span>
                    @elseif ($canDecide)
                        <a href="{{ route('admin.seller_licences.paper', $licence) }}" target="_blank" rel="noopener" class="text-indigo-700 hover:underline">{{ __('ui.view') }}</a>
                    @else
                        ✓
                    @endif
                </dd>
            </dl>
            <p class="help mt-3">{{ __('sellers.paper_note') }}</p>
        </section>

        <aside class="space-y-4">
            @include('sellers::partials.decide', ['action' => route('admin.seller_licences.decide', $licence), 'decisions' => $decisions, 'lang' => 'seller_licences'])
            <section class="card">
                <h2 class="mb-3 font-semibold">{{ __('sellers.history.title') }}</h2>
                @include('sellers::partials.history', ['history' => $history, 'forAdmin' => true])
            </section>
        </aside>
    </div>
</x-layouts.admin>
