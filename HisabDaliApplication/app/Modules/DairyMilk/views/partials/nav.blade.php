{{-- M58.02 Milk of a day, of a month, an empty sheet. Needs $at (day or month). Added by hand (batch 35). --}}
@include('dairy_cows::partials.nav', ['at' => 'milk'])
<p class="mb-3 flex flex-wrap gap-x-5 gap-y-1 text-sm print:hidden">
    @if ($at !== 'day')<a class="btn-link !px-0" href="{{ route('panel.dairy_milk.index') }}">{{ __('dairy_milk.nav.day') }}</a>@endif
    @if ($at !== 'month')<a class="btn-link !px-0" href="{{ route('panel.dairy_milk.month') }}">{{ __('dairy_milk.nav.month') }}</a>@endif
    <a class="btn-link !px-0" href="{{ route('panel.dairy_milk.blank') }}">{{ __('dairy_milk.nav.blank') }}</a>
</p>
