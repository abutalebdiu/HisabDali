{{-- M77.03 One reckoning that was written. Needs $referral, $rows, $mayManage. Added by hand (batch 45). --}}
@php use App\Support\Display; $title = __('diag_referrers.reckon.until', ['day' => Display::date($referral->until_day)]); @endphp
<x-layouts.panel :title="$title">
    <a href="{{ route('panel.diag_referrers.show', $referral->referrer_id) }}" class="btn-link !px-0">← {{ $referral->referrer->name }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $title }}@unless ($referral->stands()) <span class="rounded-full bg-gray-100 px-2 text-sm font-normal">{{ __('diag_referrers.undone') }}</span>@endunless</h1>
    <div class="max-w-3xl space-y-4">
        @include('diag_referrers::partials.rows', ['total' => $referral->total_paisa])
        @if ($referral->voucher)<p class="text-xs text-gray-600"><a href="{{ route('panel.vouchers.show', $referral->voucher_id) }}" class="hover:underline">{{ Display::digits((string) $referral->voucher->number) }}</a></p>@endif
        @if ($mayManage && $referral->stands())<details class="card" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-semibold">{{ __('diag_referrers.undo') }}</summary><form method="POST" action="{{ route('panel.diag_referrers.undo', $referral) }}" class="mt-3 space-y-3" novalidate>@csrf<p class="text-sm text-gray-600">{{ __('diag_referrers.reckon.undo_help') }}</p><x-form.text name="reason" :label="__('diag_referrers.fields.reason')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ __('diag_referrers.undo') }}</button></form></details>@endif
    </div>
</x-layouts.panel>
