{{-- M49.03 On the savings sheet of a day: instalments of loans are expected too, with the way there. Needs $day. Added by hand (batch 30). --}}
@allowed('community.association.loan.record')
@php $coopDue = \App\Modules\CoopLoans\Support\MemberLoans::dueOn(\App\Support\Access\CurrentBusiness::get(), $day); @endphp
@if ($coopDue !== [])<p class="mb-3 rounded-lg bg-sky-50 px-3 py-2 text-sm text-sky-900">{{ __('coop_loans.sheet.also', ['n' => \App\Support\Display::number(count($coopDue))]) }} <a href="{{ route('panel.coop_loans.sheet', ['day' => $day]) }}" class="underline">{{ __('coop_loans.sheet.title') }}</a></p>@endif
@endallowed
