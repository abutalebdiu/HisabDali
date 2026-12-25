{{-- M54.06 The own account on the own page of a member (/panel/my_mess includes it). Needs only $member; on the page of the manager about a member (mess_members.show) the links lead to the pages of the manager. Shows the figures of this member and nobody else's. Added by hand (batch 33). --}}
@php
    use App\Modules\Mess\Support\Mess; use App\Modules\MessMoney\Support\MemberAccount; use App\Modules\MessMoney\Support\Months;
    $messOfMine = \App\Support\Access\CurrentBusiness::get();
    $account = MemberAccount::of($messOfMine, $member, Mess::thisMonth());
    $isMine = Mess::mine()?->party_id === $member->party_id; $mayRead = \App\Support\Access\Access::allows('home.mess.account.view');
    $to = fn (string $m) => $isMine ? route('panel.mess_money.mine', ['month' => $m]) : route('panel.mess_months.member', [$m, $member]);
    $done = MemberAccount::closedMonths($messOfMine, $member, 6);
@endphp
<section class="card mb-4 max-w-2xl">
    <h2 class="mb-1 font-semibold">{{ __($isMine ? 'mess_money.mine.title' : 'mess_money.mine.title_one') }} · {{ $account['label'] }}</h2>
    @include('mess_money::partials.account', ['account' => $account])
    @if ($isMine || $mayRead)<p class="mt-3 flex flex-wrap gap-x-4 gap-y-2"><a class="btn-link !px-0" href="{{ $to(Mess::thisMonth()) }}">{{ __('mess_money.mine.more') }}</a>@foreach ($done as $m)<a class="btn-link !px-0" href="{{ $to($m) }}">{{ Months::label($m) }}</a>@endforeach</p>@endif
</section>
