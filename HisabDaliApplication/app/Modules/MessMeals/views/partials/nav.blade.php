{{-- M54.02 The pages of meals beside each other. Needs $at. Added by hand (batch 33). --}}
<nav class="mb-4 flex flex-wrap gap-x-4 gap-y-1 text-sm">
    @foreach (['index' => ['mess_meals.sheet_link', 'home.mess.meal.view'], 'month' => ['mess_meals.grid.link', 'home.mess.meal.view'], 'week' => ['mess_meals.grid.week_link', 'home.mess.meal.record'], 'settings' => ['mess_meals.settings.link', 'home.mess.account.manage']] as $page => [$words, $key])
        @if ($page !== $at)@allowed($key)<a class="btn-link !px-0" href="{{ route('panel.mess_meals.'.$page) }}">{{ __($words) }}</a>@endallowed @endif
    @endforeach
    @if (\Illuminate\Support\Facades\Route::has('panel.mess_turns.index'))<a class="btn-link !px-0" href="{{ route('panel.mess_turns.index') }}">{{ __('mess_turns.title') }}</a>@endif
</nav>
