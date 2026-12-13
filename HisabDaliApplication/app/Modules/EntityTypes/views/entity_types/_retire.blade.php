{{--
    M31.06 Retire or restore a type or a field, with the reason the status flow asks for. Added by hand.
    @include('entity_types::entity_types._retire', ['action' => route(...), 'retired' => bool, 'reason' => [min, max]])
--}}
<form method="POST" action="{{ $action }}" class="card space-y-3" novalidate>
    @csrf
    @method('PATCH')
    <h2 class="font-semibold">{{ $retired ? __('entity_types.restore') : __('entity_types.retire') }}</h2>
    @unless ($retired)
        <p class="text-xs text-gray-500">{{ __('entity_types.retire_help') }}</p>
    @endunless
    <x-form.textarea name="reason" :label="__('entity_types.fields.reason')" required :help="__('entity_types.help.reason')" maxlength="{{ $reason[1] }}" />
    <button type="submit" @class(['btn-primary !bg-indigo-600 hover:!bg-indigo-700' => $retired, 'btn-secondary' => ! $retired])>{{ $retired ? __('entity_types.restore') : __('entity_types.retire') }}</button>
</form>
