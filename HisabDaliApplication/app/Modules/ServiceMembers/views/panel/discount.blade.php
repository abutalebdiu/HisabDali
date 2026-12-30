{{-- M81.16 The discount a provider gives members, on /panel/service_prices. Needs $provider. Draws nothing while HisabDali does not ask for it and none stands there. Added by hand (batch 48). --}}
@php
    use App\Modules\ServiceBills\Support\BillFigures; use App\Modules\ServiceMembers\Support\MemberDiscounts; use App\Modules\ServiceMembers\Support\MemberSettings; use App\Support\Access\Access; use App\Support\Display;
    $manages = Access::allows('commerce.service.plan.manage');
@endphp
@if (MemberDiscounts::shows($provider) && ($manages || $provider->member_bp !== null))
    <section id="members" class="card mb-4" aria-labelledby="members-title">
        <h2 id="members-title" class="font-semibold">{{ __('service_members.panel.title') }}</h2>
        <p class="mt-1 text-sm text-gray-600">{{ __('service_members.panel.text') }}</p>
        @unless (MemberSettings::selling())<p class="mt-2 rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-900">{{ __('service_members.panel.not_yet') }}</p>@endunless
        <form method="POST" action="{{ route('panel.service_prices.members') }}" class="mt-3" novalidate>
            @csrf @method('PUT')
            <fieldset @disabled(! $manages) class="flex max-w-md flex-col gap-3">
                <x-form.number name="member_percent" :label="__('service_members.panel.percent')" :value="$provider->member_bp === null ? null : BillFigures::percent((int) $provider->member_bp, 'en')" :help="__('service_members.panel.help', ['max' => Display::number((int) MemberSettings::get('percent_max'))])" />
                @if ($manages)<div><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button></div>@endif
            </fieldset>
        </form>
    </section>
@endif
