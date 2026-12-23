{{-- M43.05 A new claim (/panel/laundry_claims/create?piece=…): the tag first when no piece is given. Needs $piece, $line, $order, $tag, $kind, $key, $today. Added by hand (batch 27). --}}
@php use App\Modules\LaundryClaims\Models\LaundryClaim; @endphp
<x-layouts.panel :title="__('laundry_claims.new')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.laundry_claims.index') }}" class="btn-link !px-0">← {{ __('laundry_claims.title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('laundry_claims.new') }}</h1>
    @if ($line === null)
        <form method="GET" action="{{ route('panel.laundry_claims.create') }}" class="card max-w-md">
            <label for="claim_tag" class="label">{{ __('laundry_claims.create.tag') }}</label>
            <div class="flex gap-2"><input type="text" id="claim_tag" name="tag" value="{{ $tag }}" maxlength="20" class="input" autofocus autocomplete="off"><button type="submit" class="btn-primary">{{ __('laundry_claims.create.find') }}</button></div>
            <p class="help">{{ __('laundry_claims.create.tag_help') }}</p>
            @if ($tag !== '')<p class="error" role="alert">{{ __('laundry_claims.create.not_found') }}</p>@endif
            @error('piece_id')<p class="error">{{ $message }}</p>@enderror
        </form>
    @else
        <form method="POST" action="{{ route('panel.laundry_claims.store') }}" enctype="multipart/form-data" class="card grid max-w-2xl gap-4" novalidate>
            @csrf <input type="hidden" name="form_key" value="{{ $key }}">
            @if ($piece)<input type="hidden" name="piece_id" value="{{ $piece->getKey() }}">@else<input type="hidden" name="line_id" value="{{ $line->getKey() }}">@endif
            <p><span class="font-medium">{{ $piece ? $piece->tagText() : $line->qtyText() }} · {{ $line->label() }}</span><span class="block text-sm text-gray-600">{{ __('laundry_claims.show.order', ['n' => $order->number()]) }} · {{ $order->name() }}</span></p>
            @error('piece_id')<p class="error">{{ $message }}</p>@enderror
            <fieldset><legend class="label">{{ __('laundry_claims.fields.kind') }}</legend>
                <div class="grid gap-2 sm:grid-cols-2">@foreach (LaundryClaim::KINDS as $one)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="kind" value="{{ $one }}" class="h-5 w-5 text-emerald-600" @checked(old('kind', $kind) === $one)> {{ __('laundry_claims.kinds.'.$one) }}</label>@endforeach</div>
                @error('kind')<p class="error">{{ $message }}</p>@enderror</fieldset>
            <x-form.date name="seen_on" :label="__('laundry_claims.fields.seen_on')" :value="$today" required />
            <x-form.textarea name="note" :label="__('laundry_claims.fields.note')" maxlength="500" rows="2" />
            <div class="grid grid-cols-2 gap-3"><x-form.number name="worth" :label="__('laundry_claims.fields.worth')" /><x-form.number name="age_months" :label="__('laundry_claims.fields.age_months')" /></div>
            <p class="help !mt-0">{{ __('laundry_claims.create.worth_help') }}</p>
            <div><label for="photo" class="label">{{ __('laundry_claims.fields.photo') }}</label><input type="file" id="photo" name="photo" accept="image/*" class="block w-full text-sm"><p class="help">{{ __('laundry_claims.create.photo_help') }}</p>@error('photo')<p class="error">{{ $message }}</p>@enderror</div>
            <div><button type="submit" class="btn-primary">{{ __('laundry_claims.create.save') }}</button></div>
        </form>
    @endif
</x-layouts.panel>
