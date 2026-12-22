{{--
    M15.01 The seller's own page (/panel/seller). Added by hand (batch 10):
    where the verification stands, the steps still open, the papers,
    sending it with the consent tick, licences, the store page and history.
--}}
@php
    use App\Modules\Sellers\Models\SellerProfile;
    use App\Support\Access\Access;
    use App\Support\Display;

    $status = $profile?->status ?? SellerProfile::DRAFT;
    $canEdit = Access::allows('commerce.seller.profile.update');
    $tone = match ($status) {
        SellerProfile::APPROVED => $why === null ? 'bg-emerald-50 text-emerald-900' : 'bg-amber-50 text-amber-900',
        SellerProfile::REJECTED, SellerProfile::SUSPENDED => 'bg-red-50 text-red-900',
        SellerProfile::MORE_INFO => 'bg-amber-50 text-amber-900',
        default => 'bg-sky-50 text-sky-900',
    };
@endphp

<x-layouts.panel :title="__('sellers.center.title')">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold">{{ __('sellers.center.title') }}</h1>
            <p class="mt-1 text-sm text-gray-600">{{ __('sellers.center.intro') }}</p>
        </div>
        @if ($canEdit && ($profile === null || $profile->isEditable()))
            <a href="{{ route('panel.seller.edit') }}" class="btn-primary">{{ __($profile === null ? 'sellers.center.start' : 'sellers.center.edit') }}</a>
        @endif
    </div>

    <section class="mb-4 rounded-xl px-4 py-3 {{ $tone }}">
        <p class="flex flex-wrap items-center gap-2 font-medium">
            {{ __('sellers.fields.status') }}:
            @include('sellers::partials.status', ['status' => $status, 'label' => __('sellers.options.status.'.$status)])
            @if ($profile)
                <span class="text-xs font-normal">{{ Display::digits($profile->application_no) }}</span>
            @endif
        </p>
        <p class="mt-1 text-sm">{{ __('sellers.center.status_text.'.($profile === null ? 'none' : $status)) }}</p>
        @if ($profile?->decision_reason && in_array($status, [SellerProfile::MORE_INFO, SellerProfile::REJECTED, SellerProfile::SUSPENDED], true))
            <p class="mt-2 text-sm"><span class="font-medium">{{ __('sellers.center.reason') }}:</span> {{ $profile->decision_reason }}</p>
        @endif
        @if ($status === SellerProfile::APPROVED && $why !== null)
            <p class="mt-2 text-sm font-medium">{{ __('sellers.not_publish.'.$why) }}</p>
        @endif
    </section>
    @error('status')<p class="alert-error" role="alert">{{ $message }}</p>@enderror

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            @if ($profile)
                <section class="card">
                    <h2 class="font-semibold">{{ __('sellers.center.details') }}</h2>
                    <dl class="mt-3 grid grid-cols-[8rem_1fr] gap-x-4 gap-y-2 text-sm">
                        <dt class="text-gray-500">{{ __('sellers.fields.seller_kind') }}</dt><dd>{{ $profile->kindLabel() }}</dd>
                        <dt class="text-gray-500">{{ __('sellers.fields.full_name') }}</dt><dd>{{ $canEdit ? $profile->full_name : '••••' }}</dd>
                        <dt class="text-gray-500">{{ __('sellers.fields.nid') }}</dt><dd>{{ Display::digits((string) $profile->maskedSensitive('nid')) ?: '—' }}</dd>
                        <dt class="text-gray-500">{{ __('sellers.fields.mobile') }}</dt><dd>{{ Display::digits((string) $profile->maskedSensitive('mobile')) ?: '—' }}</dd>
                        <dt class="text-gray-500">{{ __('sellers.fields.address') }}</dt><dd>{{ $canEdit ? $profile->address : '••••' }}</dd>
                    </dl>
                    <p class="help mt-3">{{ __('sellers.center.private') }}</p>
                </section>

                <section class="card">
                    <h2 class="font-semibold">{{ __('sellers.center.papers') }}</h2>
                    <ul class="mt-3 divide-y divide-gray-100 text-sm">
                        @foreach (array_unique([...$needed, ...$papers->keys()->all()]) as $kind)
                            <li class="flex items-center justify-between gap-3 py-2">
                                <span>{{ __('sellers.papers.'.$kind) }}</span>
                                @if ($papers->has($kind))
                                    @if ($canEdit)
                                        <a href="{{ route('panel.seller.paper', $papers[$kind]) }}" target="_blank" rel="noopener" class="btn-link">{{ __('ui.view') }}</a>
                                    @else
                                        <span class="text-emerald-700">✓</span>
                                    @endif
                                @else
                                    <span class="text-amber-700">{{ __('sellers.center.not_given') }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>

                @if ($profile->canSubmit())
                    <section class="card">
                        <h2 class="font-semibold">{{ __('sellers.center.send_title') }}</h2>
                        @if ($missing !== [])
                            <p class="mt-2 text-sm text-gray-700">{{ __('sellers.center.missing') }}</p>
                            <ul class="mt-2 list-disc pl-5 text-sm text-gray-700">
                                @foreach ($missing as $key => $label)
                                    <li>
                                        {{ $label }}
                                        @if (str_starts_with($key, 'licence:'))
                                            @allowed('commerce.seller.licence.create')
                                                <a href="{{ route('panel.seller_licences.create', ['type' => substr($key, 8)]) }}" class="btn-link">{{ __('sellers.center.add_licence') }}</a>
                                            @endallowed
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            @allowed('commerce.seller.profile.submit')
                                <form method="POST" action="{{ route('panel.seller.submit') }}" class="mt-3">
                                    @csrf
                                    <label class="flex items-start gap-3 text-sm">
                                        <input type="checkbox" name="consent" value="1" class="mt-1 h-4 w-4 rounded border-gray-300 text-emerald-600">
                                        <span>{{ __('sellers.center.consent') }}</span>
                                    </label>
                                    @error('consent')<p class="error">{{ $message }}</p>@enderror
                                    <button type="submit" class="btn-primary mt-4">{{ __('sellers.center.send') }}</button>
                                </form>
                            @endallowed
                        @endif
                    </section>
                @endif
            @else
                <section class="card">
                    <h2 class="font-semibold">{{ __('sellers.center.how_title') }}</h2>
                    <ol class="mt-3 list-decimal space-y-1 pl-5 text-sm text-gray-700">
                        @foreach (__('sellers.center.how') as $step)
                            <li>{{ $step }}</li>
                        @endforeach
                    </ol>
                </section>
            @endif
        </div>

        <aside class="space-y-4">
            <section class="card">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-semibold">{{ __('seller_licences.title') }}</h2>
                    @allowed('commerce.seller.licence.view')
                        <a href="{{ route('panel.seller_licences.index') }}" class="btn-link">{{ __('sellers.center.all') }}</a>
                    @endallowed
                </div>
                @forelse ($licences as $licence)
                    <p class="mt-2 flex items-center justify-between gap-2 text-sm">
                        <span>{{ $licence->typeLabel() }}<span class="block text-xs text-gray-500">{{ $licence->premisesLabel() }}</span></span>
                        @include('sellers::partials.status', ['status' => $licence->status, 'label' => $licence->statusLabel()])
                    </p>
                @empty
                    <p class="mt-2 text-sm text-gray-600">{{ __('seller_licences.none') }}</p>
                @endforelse
            </section>

            @allowed('commerce.seller.store.view')
                <section class="card">
                    <h2 class="font-semibold">{{ __('seller_store.title') }}</h2>
                    <p class="mt-2 text-sm text-gray-600">{{ __($store?->is_published ? 'seller_store.state_on' : 'seller_store.state_off') }}</p>
                    <a href="{{ route('panel.seller_store.edit') }}" class="btn-secondary mt-3">{{ __('seller_store.open') }}</a>
                </section>
            @endallowed

            @if ($history->isNotEmpty())
                <section class="card">
                    <h2 class="mb-3 font-semibold">{{ __('sellers.history.title') }}</h2>
                    @include('sellers::partials.history', ['history' => $history, 'forAdmin' => false])
                </section>
            @endif
        </aside>
    </div>
</x-layouts.panel>
