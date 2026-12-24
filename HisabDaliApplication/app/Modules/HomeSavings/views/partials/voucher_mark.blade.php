{{-- M52.03 On the page of a voucher (Vouchers): which saving it belongs to. Needs $voucher. Added by hand (batch 32). --}}
@php $saving = \App\Modules\HomeSavings\Models\HomeSaving::query()->whereKey($voucher->operation_id)->first(); @endphp
@if ($saving)<p class="mb-4 text-sm">@allowed('home.personal.saving.view')<a href="{{ route('panel.home_savings.show', $saving) }}" class="btn-link !px-0">{{ __('home_savings.mark', ['name' => $saving->name()]) }}</a>@endallowed</p>@endif
