{{-- M77.03 On the page of a voucher: the doctor it is of, for who may see his account. Needs $voucher. Added by hand (batch 45). --}}
@allowed('health.diagnostic.referrer.view')
    @php $diagReferralId = (string) (((array) $voucher->meta)['diag_referral_id'] ?? ''); $diagDoctor = $diagReferralId !== '' ? null : \App\Modules\DiagReferrers\Models\DiagReferrer::query()->where('party_id', $voucher->party_id)->value('id'); @endphp
    @if ($diagReferralId !== '')<p class="mb-4 text-sm"><a href="{{ route('panel.diag_referrers.referral', $diagReferralId) }}" class="btn-link !px-0">{{ __('diag_referrers.of_voucher') }}</a></p>
    @elseif ($diagDoctor)<p class="mb-4 text-sm"><a href="{{ route('panel.diag_referrers.show', $diagDoctor) }}" class="btn-link !px-0">{{ __('diag_referrers.of_voucher') }}</a></p>@endif
@endallowed
