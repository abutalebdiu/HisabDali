{{-- M65 Taking something back, with one question before it and no field for words. Needs $action. Added by hand (batch 39). --}}
<details class="inline-block text-sm"><summary class="cursor-pointer text-red-700">{{ __('mfs_commissions.undo.button') }}</summary>
    <form method="POST" action="{{ $action }}" class="mt-1 flex items-center gap-2">@csrf <span>{{ __('mfs_commissions.undo.sure') }}</span><button type="submit" class="btn-danger !px-3 !py-1.5">{{ __('ui.yes') }}</button></form>
</details>
