{{-- M70.03, M71.03, M72.03 "পাওনা ৳500" or "আগাম ৳200". Needs $paisa. Added by hand (batch 42). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
@if ($paisa > 0)<span class="font-semibold tabular-nums">{{ __('work_wages.owed') }} {{ Money::show($paisa) }}</span>@elseif ($paisa < 0)<span class="tabular-nums text-amber-900">{{ __('work_wages.ahead') }} {{ Money::show(-$paisa) }}</span>@else<span class="text-gray-500">{{ __('work_wages.even') }}</span>@endif
