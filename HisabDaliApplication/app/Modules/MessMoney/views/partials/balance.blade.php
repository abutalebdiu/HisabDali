{{-- M54.04 What somebody gets or owes, in words and colour. Needs $paisa. Added by hand (batch 33). --}}
<strong @class(['whitespace-nowrap', 'text-emerald-800' => $paisa > 0, 'text-amber-800' => $paisa < 0])>{{ \App\Modules\MessMoney\Support\MemberAccount::said($paisa) }}</strong>
