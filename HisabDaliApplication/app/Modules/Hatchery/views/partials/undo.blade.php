{{-- M85.05 Taking something back with a reason. Needs $url, $id (unique on the page), $word, $help. Added by hand (batch 47). --}}
<details class="text-sm"><summary class="cursor-pointer text-red-700">{{ $word }}</summary>
    <form method="POST" action="{{ $url }}" class="mt-2 space-y-2" novalidate>@csrf
        <x-form.textarea name="reason" :id="'reason_'.$id" :label="__('hatchery.fields.reason')" required maxlength="200" rows="2" :help="$help" />
        <button type="submit" class="btn-danger">{{ $word }}</button></form>
</details>
