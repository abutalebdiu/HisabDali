{{--
    M32.13 / M32.11 Discounts of the fee (platform admin),
    /admin/billing/discounts. Added by hand: steps by the owner's n-th
    business, months paid at once, an example, and the owners it reaches now.
--}}
@php
    use App\Modules\Billing\Support\BillingAdminKeys;
    use App\Modules\Billing\Support\BillingSettings;
    use App\Modules\Billing\Support\FeeSettings;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;

    $steps = array_values((array) old('steps', $settings['discount_steps']));
    $terms = array_values((array) old('terms', $settings['terms']));
    $example = collect(FeeSettings::plans())->firstWhere('price_paisa', '>', 0);
@endphp

<x-layouts.admin :title="__('billing_discounts.title')">
    @include('billing::partials.nav', ['active' => 'discounts'])
    <h1 class="text-xl sm:text-2xl font-semibold">{{ __('billing_discounts.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('billing_discounts.intro') }}</p>

    <form method="POST" action="{{ route('admin.billing_discounts.update') }}" class="space-y-6" novalidate>
        @csrf
        @method('PUT')

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('billing_discounts.steps_title') }}</h2>
            <label class="mt-3 flex items-start">
                {{ \App\Support\TickBox::mark('multi_discount_enabled') }}<input type="checkbox" name="multi_discount_enabled" value="1" @checked(\App\Support\TickBox::on('multi_discount_enabled', $settings['multi_discount_enabled'])) class="mr-3 mt-1 h-4 w-4 rounded border-gray-300 text-indigo-600">
                <span class="min-w-0 flex-1"><span class="block text-sm font-medium text-gray-900">{{ __('billing_discounts.on') }}</span><span class="help block">{{ __('billing_discounts.on_help') }}</span></span>
            </label>
            <div class="mt-4 max-w-xl space-y-2">
                <div class="grid grid-cols-2 gap-3 text-xs font-medium text-gray-500"><span>{{ __('billing_discounts.fields.from') }}</span><span>{{ __('billing_discounts.fields.percent') }}</span></div>
                @for ($i = 0; $i < (int) BillingSettings::get('discount_steps_max'); $i++)
                    <div class="grid grid-cols-2 gap-3">
                        <x-form.number :name="'steps['.$i.'][from]'" :value="$steps[$i]['from'] ?? null" :decimals="0" :aria-label="__('billing_discounts.fields.from')" />
                        <x-form.number :name="'steps['.$i.'][percent]'" :value="$steps[$i]['percent'] ?? null" :decimals="0" :aria-label="__('billing_discounts.fields.percent')" />
                    </div>
                @endfor
            </div>
            <p class="help mt-2">{{ __('billing_discounts.steps_help') }}</p>
            @error('steps')<p class="error">{{ $message }}</p>@enderror
            @if ($example && $settings['multi_discount_enabled'])
                <p class="mt-3 text-sm text-gray-600">{{ __('billing_discounts.example', [
                    'plan' => FeeSettings::planName($example['key']),
                    'first' => Money::show(FeeSettings::priceFor($example['key'], 1)),
                    'second' => Money::show(FeeSettings::priceFor($example['key'], 2)),
                    'third' => Money::show(FeeSettings::priceFor($example['key'], 3)),
                ]) }}</p>
            @endif
        </section>

        <section class="card">
            <h2 class="font-semibold text-gray-900">{{ __('billing_discounts.terms_title') }}</h2>
            <p class="mt-1 text-sm text-gray-500">{{ __('billing_discounts.terms_help') }}</p>
            <div class="mt-4 max-w-2xl space-y-2">
                <div class="grid grid-cols-3 gap-3 text-xs font-medium text-gray-500"><span>{{ __('billing_discounts.fields.months') }}</span><span>{{ __('billing_discounts.fields.percent') }}</span><span>{{ __('billing_discounts.fields.free_months') }}</span></div>
                @for ($i = 0; $i < (int) BillingSettings::get('terms_max'); $i++)
                    <div class="grid grid-cols-3 gap-3">
                        <x-form.number :name="'terms['.$i.'][months]'" :value="$terms[$i]['months'] ?? null" :decimals="0" :aria-label="__('billing_discounts.fields.months')" />
                        <x-form.number :name="'terms['.$i.'][percent]'" :value="$terms[$i]['percent'] ?? null" :decimals="2" :aria-label="__('billing_discounts.fields.percent')" />
                        <x-form.number :name="'terms['.$i.'][free_months]'" :value="$terms[$i]['free_months'] ?? null" :decimals="0" :aria-label="__('billing_discounts.fields.free_months')" />
                    </div>
                @endfor
            </div>
            @error('terms')<p class="error">{{ $message }}</p>@enderror
        </section>

        <section class="card">
            <x-form.textarea name="change_reason" :label="__('billing_settings.fields.change_reason')" maxlength="200" rows="2" required />
            @allowed(BillingAdminKeys::SETTINGS_UPDATE)
            <button type="submit" class="btn-primary mt-4 !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>
            @endallowed
        </section>
    </form>

    <section class="card mt-6">
        <h2 class="font-semibold text-gray-900">{{ __('billing_discounts.owners_title', ['count' => Display::number((string) $owners->total())]) }}</h2>
        @unless ($enabled)<p class="mt-1 text-sm text-gray-500">{{ __('billing_discounts.fees_off') }}</p>@endunless
        @if ($owners->isEmpty())
            <p class="mt-2 text-sm text-gray-600">{{ __('billing_discounts.no_owners') }}</p>
        @else
            <ul class="mt-3 divide-y divide-gray-100 text-sm">
                @foreach ($owners as $owner)
                    <li class="py-2">
                        <p class="font-medium text-gray-900">{{ $owner->name }}</p>
                        <p class="text-gray-600">
                            @foreach ($rows[$owner->id] ?? [] as $row)
                                <span class="mr-3 inline-block">{{ $row['name'] }}: {{ $row['why'] === 'free' ? __('billing.free') : Display::number((string) $row['percent']).'%' }}@if ($row['why'] === 'limited') ({{ __('business_subscriptions.options.status.limited') }})@endif</span>
                            @endforeach
                        </p>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $owners->links() }}</div>
        @endif
    </section>
</x-layouts.admin>
