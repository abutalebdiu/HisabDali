{{-- M53.03 On the page of the monthly budget (Budgets) of a family: the year's budget stands apart. Prints nothing for others. Added by hand (batch 33). --}}
@if (\App\Modules\Family\Support\Family::on(\App\Support\Access\CurrentBusiness::get()))
    @allowed('home.family.year.view')<p class="help mt-3">{{ __('family_year.year_apart') }} <a class="btn-link !px-0" href="{{ route('panel.family_year.index') }}">{{ __('family_year.title') }}</a></p>@endallowed
@endif
