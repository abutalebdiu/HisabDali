{{-- M33.05 Take something back, with a reason. Needs $url, $label, $help. Added by hand (batch 25). --}}
@php use App\Modules\Vouchers\Support\VoucherSettings; $undoId = 'reason_'.substr(md5($url), 0, 6); @endphp
<details class="card mt-3 max-w-2xl print:hidden" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ $label }}</summary>
    <form method="POST" action="{{ $url }}" class="mt-3 space-y-3" novalidate>@csrf
        <x-form.textarea name="reason" :id="$undoId" :label="__('depreciation.fields.reason')" required minlength="{{ VoucherSettings::range('reason')[0] }}" maxlength="{{ VoucherSettings::range('reason')[1] }}" :help="$help" />
        <button type="submit" class="btn-danger">{{ $label }}</button>
    </form>
</details>
