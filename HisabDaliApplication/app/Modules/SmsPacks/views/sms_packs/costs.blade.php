{{--
    M24.12 Gateway cost per SMS segment and the masking fee (platform settings sms.*).
    Added by hand. Saved as the settings row "sms_packs.costs"; packs priced below
    the new non-masking cost are listed under the form.
--}}
@php
    use App\Modules\SmsPacks\Support\SmsAdminKeys;
    use App\Support\Access\Access;
    $canEdit = Access::allows(SmsAdminKeys::PRICE_UPDATE);
@endphp

<x-layouts.admin :title="__('sms_packs.costs.title')">
    @include('sms_packs::sms_packs._nav', ['active' => 'costs'])
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('sms_packs.costs.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('sms_packs.costs.intro') }}</p>

    <form method="POST" action="{{ route('admin.sms_packs.update_costs') }}" class="card max-w-3xl" novalidate>
        @csrf
        @method('PUT')
        <fieldset @disabled(! $canEdit) class="grid gap-4 sm:grid-cols-3">
            <x-form.number name="cost_per_segment_nonmasking" :label="__('sms_packs.costs.nonmasking')" :value="$costs['cost_per_segment_nonmasking']" required :decimals="4" />
            <x-form.number name="cost_per_segment_masking" :label="__('sms_packs.costs.masking')" :value="$costs['cost_per_segment_masking']" required :decimals="4" />
            <x-form.number name="masking_monthly_fee" :label="__('sms_packs.costs.fee')" :value="$costs['masking_monthly_fee']" required :decimals="2" />
        </fieldset>
        @if ($canEdit)
            <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700 mt-6">{{ __('ui.save') }}</button>
        @endif
    </form>

    <section class="card max-w-3xl mt-4">
        <h2 class="font-semibold mb-2">{{ __('sms_packs.costs.below_title') }}</h2>
        @if ($belowCost->isEmpty())
            <p class="text-sm text-gray-600">{{ __('sms_packs.costs.none_below') }}</p>
        @else
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($belowCost as $pack)
                    <li class="py-2 flex items-center justify-between gap-3">
                        <a href="{{ route('admin.sms_packs.show', $pack) }}" class="text-indigo-700 hover:underline">{{ $pack->label() }}</a>
                        <span class="text-rose-700">{{ $pack->pricePerSmsText() }} · {{ $pack->marginText() }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-layouts.admin>
