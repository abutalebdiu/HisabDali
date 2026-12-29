{{-- M67.05 "পাওনা ৳500" or "আগাম ৳200". Needs $paisa. Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
@if ($paisa > 0)<span class="font-semibold tabular-nums">{{ __('baker_wages.owed') }} {{ Money::show($paisa) }}</span>@elseif ($paisa < 0)<span class="tabular-nums text-amber-900">{{ __('baker_wages.ahead') }} {{ Money::show(-$paisa) }}</span>@else<span class="text-gray-500">{{ __('baker_wages.even') }}</span>@endif
