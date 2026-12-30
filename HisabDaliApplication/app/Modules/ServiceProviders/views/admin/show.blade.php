{{-- M81.02 One provider as the admin sees it (/admin/service_providers/{id}). Needs $provider, $offers, $decisions, $own, $missing, $verified, $papers, $kinds, $identity, $left, $stops (M81.10), $moduleOn, $history. Added by hand (batch 22). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceCatalog\Support\Slots; use App\Support\Access\Access; use App\Support\Display;
    $t = fn (string $key, array $v = []) => __('service_providers.admin.'.$key, $v);
    $f = fn (string $key) => __('service_providers.fields.'.$key);
    $may = Access::allows('admin.service_provider.decide');
    $check = Access::allows('admin.service_provider.check');
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '-';
    $business = $provider->business;
@endphp
<x-layouts.admin :title="$provider->name">
    <a href="{{ route('admin.service_providers.index', ['status' => $provider->state]) }}" class="btn-link !px-0 !text-indigo-700">← {{ $t('title') }}</a>
    <div class="mt-2 mb-4 flex flex-wrap items-center gap-3">
        <h1 class="text-xl font-semibold">{{ $provider->name }}</h1>
        @if ($verified)@include('identity_checks::partials.mark')@endif
        <span class="font-mono text-sm text-gray-500">{{ $provider->number }}</span>
        @include('service_providers::partials.state')
        @if ($provider->resting)<span class="text-sm text-amber-800">{{ __('service_providers.public.resting') }}</span>@endif
    </div>
    @if ($provider->old_name)<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $t('renamed_text', ['when' => $time($provider->renamed_at), 'name' => $provider->old_name]) }}</p>@endif
    @if ($missing !== [])<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('service_providers.errors.missing', ['list' => collect($missing)->map(fn ($m) => __('service_providers.missing.'.$m))->join(', ')]) }}</p>@endif
    @unless ($moduleOn)<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $t('module_off') }}</p>@endunless

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            @include('service_ratings::partials.admin_provider')
            @include('service_providers::admin.checks')
            <section class="card">
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[14rem_1fr]">
                    <dt class="text-gray-500">{{ $t('business') }}</dt><dd>{{ $business->name }} ({{ $t('business_states.'.$business->status) }})</dd>
                    <dt class="text-gray-500">{{ $t('owner') }}</dt><dd>{{ $business->owner?->name ?? '-' }} · {{ $t($verified ? 'verified_owner' : 'not_verified') }}</dd>
                    <dt class="text-gray-500">{{ $t('mobile') }}</dt><dd>{{ Display::digits($may || $check ? (string) $business->owner?->localMobile() : (string) App\Support\Audit\Mask::mobile((string) $business->owner?->mobile)) ?: '-' }}</dd>
                    <dt class="text-gray-500">{{ $f('kind') }}</dt><dd>{{ __('service_providers.kinds.'.$provider->kind) }}@if ($provider->experience_years !== null) · {{ __('service_providers.public.years', ['count' => Display::number($provider->experience_years)]) }}@endif</dd>
                    <dt class="text-gray-500">{{ $f('district') }}</dt><dd>{{ $provider->placeLabel() }}</dd>
                    <dt class="text-gray-500">{{ $f('areas') }}</dt><dd>@forelse ($provider->areaLabels() as $area)<span class="block">{{ $area }}</span>@empty - @endforelse</dd>
                    <dt class="text-gray-500">{{ $f('visit') }}</dt><dd>{{ $provider->visit_paisa === null ? '-' : Money::show($provider->visit_paisa) }}</dd>
                    <dt class="text-gray-500">{{ $f('at_once') }}</dt><dd>{{ Display::number($provider->at_once) }}</dd>
                    <dt class="text-gray-500">{{ $f('about') }}</dt><dd class="whitespace-pre-line">{{ $provider->about ?? '-' }}</dd>
                    @if ($provider->reason)<dt class="text-gray-500">{{ $f('reason') }}</dt><dd>{{ $provider->reason }}</dd>@endif
                </dl>
                <a href="{{ route('services.provider', $provider->slug) }}" @class(['mt-3 inline-block text-sm text-indigo-700 hover:underline', 'hidden' => ! $provider->isActive() || ! $moduleOn || $business->status !== 'active'])>{{ $t('public') }}</a>
            </section>
            <section class="card overflow-x-auto">
                <h2 class="mb-2 font-semibold">{{ $t('prices') }}</h2>
                @if ($offers->isEmpty())<p class="text-sm text-gray-600">{{ $t('no_prices') }}</p>@else
                    <table class="table"><tbody>
                        @foreach ($offers as $offer)
                            @php $prices = $offer->prices->keyBy(fn ($p) => (string) $p->service_option_id); @endphp
                            <tr @class(['text-gray-400' => ! $offer->is_on])>
                                <td>{{ $offer->item->label() }}@unless ($offer->is_on) ({{ $t('off') }})@endunless<span class="block text-xs text-gray-500">{{ $offer->item->category->label() }}@if ($offer->note) · {{ $offer->note }}@endif</span></td>
                                <td class="text-right">
                                    @if ($offer->item->isQuoted())
                                        {{ __('service_providers.public.visit_charge') }}: {{ ($visit = $offer->visit_paisa ?? $provider->visit_paisa) === null ? '-' : Money::show($visit) }}
                                    @else
                                        @foreach ($offer->item->options as $option)@if ($prices->has((string) $option->id))<span class="block whitespace-nowrap">{{ $option->label() }}: {{ Money::show($prices[(string) $option->id]->price_paisa) }}@if ($offer->item->price_type === 'hourly') {{ __('service_providers.public.per_hour') }}@endif</span>@endif @endforeach
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody></table>
                @endif
            </section>
            @include('service_plans::partials.admin_provider')
            @if ($provider->rates->isNotEmpty())
                <section class="card overflow-x-auto">
                    <h2 class="mb-2 font-semibold">{{ $t('rates') }}</h2>
                    <table class="table"><tbody>@foreach ($provider->rates as $rate)<tr><td>{{ __('service_providers.prices.rate_kinds.'.$rate->kind) }}</td><td>{{ $rate->name }}</td><td class="whitespace-nowrap text-right">{{ Money::show($rate->price_paisa) }} {{ $rate->unit }}</td></tr>@endforeach</tbody></table>
                </section>
            @endif
            <section class="card">
                <h2 class="mb-2 font-semibold">{{ $t('times') }}</h2>
                @php $week = array_filter((array) $provider->week); @endphp
                @if ($week === [])<p class="text-sm text-gray-600">{{ $t('no_times') }}</p>@else
                    <dl class="space-y-1 text-sm">@foreach ([6, 0, 1, 2, 3, 4, 5] as $day)@isset ($week[$day])<div class="sm:flex sm:gap-4"><dt class="w-32 text-gray-500">{{ __('service_providers.times.days.'.$day) }}</dt><dd>{{ collect($week[$day])->map(fn ($s) => Slots::label($s))->join(', ') }}</dd></div>@endisset @endforeach</dl>
                @endif
            </section>
        </div>
        <aside class="space-y-4">
            @if ($may && $decisions !== [])
                @if ($own)<p class="card text-sm text-gray-700">{{ $t('own') }}</p>@else
                    <form method="POST" action="{{ route('admin.service_providers.decide', $provider) }}" class="card space-y-3" novalidate>
                        @csrf
                        <h2 class="font-semibold">{{ $t('decide') }}</h2>
                        <x-form.select name="decision" :label="$f('decision')" :options="array_intersect_key(__('service_providers.admin.decisions'), array_flip($decisions))" :value="count($decisions) === 1 ? $decisions[0] : null" required />
                        <x-form.textarea name="reason" :label="$f('reason')" :help="$t('reason_help')" maxlength="500" />
                        <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ $t('decide') }}</button>
                    </form>
                @endif
            @endif
            <section class="card text-sm">
                <h2 class="mb-2 font-semibold">{{ $t('history') }}</h2>
                <ol class="space-y-2">@foreach ($history as $row)<li>{{ $row->summary }}<span class="block text-xs text-gray-500">{{ $time($row->created_at) }}@if ($row->actor_name) · {{ $row->actor_name }}@endif</span>@if ($row->meta['reason'] ?? null)<span class="block text-gray-600">{{ $row->meta['reason'] }}</span>@endif</li>@endforeach</ol>
            </section>
        </aside>
    </div>
</x-layouts.admin>
