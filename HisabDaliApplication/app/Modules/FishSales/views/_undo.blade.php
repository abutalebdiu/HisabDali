{{-- M85.04 Taking back, with a reason. Needs $url, $word, $help, $id. Added by hand (batch 47). --}}
@php use App\Modules\Vouchers\Support\VoucherSettings; @endphp
<details class="mt-3 text-sm"><summary class="cursor-pointer font-medium text-red-700">{{ $word }}</summary>
    <form method="POST" action="{{ $url }}" class="mt-3 space-y-3" novalidate>@csrf
        <x-form.textarea name="reason" :id="'reason_'.$id" :label="__('fish_sales.fields.reason')" required minlength="{{ VoucherSettings::range('reason')[0] }}" maxlength="200" :help="$help" />
        <button type="submit" class="btn-danger">{{ $word }}</button>
    </form>
</details>
