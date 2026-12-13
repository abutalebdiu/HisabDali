{{--
    M33.01 Archive / sell / retire with a reason and a date (BR-M33.01-05).
    Params: action (URL), usesCount (int: running uses; the server refuses
    with MSG-M33.01-05 anyway). Added by hand.
--}}
<details class="rounded-xl border border-gray-200 p-3" @if ($errors->hasAny(['status', 'reason', 'on'])) open @endif>
    <summary class="cursor-pointer font-medium">{{ __('assets.close_title') }}</summary>
    @if (($usesCount ?? 0) > 0)
        <p class="help !text-amber-700">{{ __('assets.close_in_use') }}</p>
    @endif
    <form method="POST" action="{{ $action }}" class="mt-3 space-y-3">
        @csrf
        <x-form.select name="status" :label="__('assets.fields.status')" :options="collect(['archived', 'sold', 'retired'])->mapWithKeys(fn ($s) => [$s => __('assets.close_as.'.$s)])->all()" value="archived" required />
        <x-form.text name="reason" :label="__('assets.fields.status_reason')" maxlength="250" :help="__('assets.help.status_reason')" />
        <x-form.date name="on" :label="__('assets.fields.status_on')" :value="now('Asia/Dhaka')->toDateString()" />
        <button class="btn-secondary w-full justify-center">{{ __('assets.close') }}</button>
    </form>
</details>
