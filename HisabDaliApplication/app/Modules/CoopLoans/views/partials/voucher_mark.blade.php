{{-- M49.03 On the page of a voucher: the loan of a member it belongs to. Needs $voucher. Added by hand (batch 30). --}}
@php $coopLoanId = $voucher->operation_id === null ? null : \App\Modules\CoopLoans\Models\CoopLoan::query()->whereIn('loan_id', fn ($q) => $q->select('id')->from('loans')->where('operation_id', $voucher->operation_id))->value('id'); @endphp
@if ($coopLoanId)@allowed('community.association.loan.view')<p class="mb-4 mt-2 text-sm"><a href="{{ route('panel.coop_loans.show', $coopLoanId) }}" class="underline">{{ __('coop_loans.to_loan') }}</a></p>@endallowed @endif
