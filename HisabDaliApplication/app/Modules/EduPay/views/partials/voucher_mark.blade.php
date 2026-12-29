{{-- M74.04 On the page of a voucher: the teacher of the pay it is about. Needs $voucher. Added by hand (batch 44). --}}
@php $row = \App\Modules\EduPay\Support\PayKeeper::rowOf($voucher); @endphp
@if ($row && \App\Support\Access\Access::allows('education.coaching.pay.view'))<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.coaching_pay.teacher', $row->teacher_id) }}" class="underline">{{ $row->teacher->name() }}: {{ __('edu_pay.title') }}</a></p>@endif
