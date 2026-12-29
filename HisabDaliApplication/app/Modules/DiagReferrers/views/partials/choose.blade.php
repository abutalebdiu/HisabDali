{{-- M77.03 On the form of a bill: who sent the patient (field referrer). Optional $value (id). Nothing at all while the centre has no doctor on its list. Added by hand (batch 45). --}}
@php $diagReferrers = \App\Modules\DiagReferrers\Support\Referrers::options(\App\Support\Access\CurrentBusiness::get(), $value ?? null); @endphp
@if ($diagReferrers !== [])<x-form.select name="referrer" :label="__('diag_referrers.choose')" :options="$diagReferrers" :value="$value ?? null" />@endif
