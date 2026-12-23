{{-- M46.01 Write down or change a job. Needs $job (null = new), $start, $fixed (customer and price are those of a quotation), $prices (may see them), $proofs (a proof was shown), $key, $customers. Added by hand (batch 28). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\PressRates\Support\PressWords;
    $new = $job === null; $title = $new ? __('press_jobs.new') : __('press_jobs.edit_title', ['n' => $job->number()]); $v = fn (string $k) => $start[$k] ?? null; $f = fn (string $k) => __('press_jobs.fields.'.$k); $h = fn (string $k) => __('press_jobs.help.'.$k);
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $new ? route('panel.press_jobs.index') : route('panel.press_jobs.show', $job) }}" class="btn-link !px-0">← {{ $new ? __('press_jobs.title') : $job->number() }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @if ($new && $v('number'))<p class="mb-3 text-sm text-gray-700">{{ __('press_jobs.taken_from', ['n' => $v('number')]) }}</p>@endif
    <form method="POST" action="{{ $new ? route('panel.press_jobs.store') : route('panel.press_jobs.update', $job) }}" class="mt-3 max-w-3xl space-y-4" novalidate>
        @csrf @unless ($new) @method('PUT') @endunless
        @if ($new)<input type="hidden" name="form_key" value="{{ $key }}">@foreach (['estimate_id', 'estimate_option', 'quotation_id', 'quotation_line'] as $k)@if ($v($k) !== null)<input type="hidden" name="{{ $k }}" value="{{ $v($k) }}">@endif @endforeach @endif
        @foreach (['estimate_id', 'quotation_id'] as $k)@error($k)<p class="alert-error" role="alert">{{ $message }}</p>@enderror @endforeach
        <section class="card grid gap-4 sm:grid-cols-2">
            @if ($fixed)<p class="text-sm sm:col-span-2"><span class="text-gray-600">{{ $f('party_id') }}:</span> <strong>{{ $job?->customer_name ?? $v('customer_name') }}</strong></p>
            @else
                @if ($customers !== [])<div class="sm:col-span-2"><x-form.select name="party_id" :label="$f('party_id')" :value="$v('party_id')" :options="$customers" /></div>@endif
                <x-form.text name="customer_name" :label="$f('customer_name')" :value="$v('party_id') ? null : $v('customer_name')" maxlength="100" :help="$customers === [] ? null : $h('customer_name')" /><x-form.mobile name="mobile" :label="$f('mobile')" :value="$v('mobile')" :help="$h('mobile')" />
            @endif
        </section>
        <section class="card grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><x-form.text name="name" :label="$f('name')" :value="$v('name')" required maxlength="120" :help="$h('name')" /></div>
            <x-form.select name="kind" :label="$f('kind')" :value="$v('kind')" :options="__('press_estimates.kinds')" required /><x-form.number name="quantity" :decimals="0" :label="$f('quantity')" :value="$v('quantity')" required />
            <x-form.date name="due_on" :label="$f('due_on')" :value="$v('due_on')" required /><x-form.text type="time" name="due_time" :label="$f('due_time')" :value="$v('due_time')" />
            <x-form.checkbox name="urgent" :label="$f('urgent')" :checked="(bool) $v('urgent')" />
            @if ($prices)@if ($fixed)<p class="text-sm sm:col-span-2"><span class="text-gray-600">{{ $f('price') }}:</span> <strong>{{ $v('price_paisa') === null ? '-' : Money::show((int) $v('price_paisa')) }}</strong> <span class="text-gray-600">{{ $h('price_fixed') }}</span></p>@else<x-form.number name="price" :label="$f('price')" :value="PressWords::box($v('price_paisa'))" :help="$h('price')" />@endif @endif
        </section>
        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.text name="size" :label="$f('size')" :value="$v('size')" maxlength="120" :help="$h('size')" /><x-form.text name="paper" :label="$f('paper')" :value="$v('paper')" maxlength="200" :help="$h('paper')" />
            <x-form.text name="colours" :label="$f('colours')" :value="$v('colours')" maxlength="80" :help="$h('colours')" /><x-form.text name="finishing" :label="$f('finishing')" :value="$v('finishing')" maxlength="300" :help="$h('finishing')" />
            <div class="sm:col-span-2"><x-form.text name="file_place" :label="$f('file_place')" :value="$v('file_place')" maxlength="200" :help="$h('file_place')" /></div>
            <div class="sm:col-span-2"><x-form.textarea name="notes" rows="3" :label="$f('notes')" :value="$v('notes')" maxlength="1000" /></div>
        </section>
        {{-- Once a proof was shown (M46.03), the answer is written there. --}}
        @unless ($proofs)<section class="card grid gap-4 sm:grid-cols-2"><h2 class="font-semibold sm:col-span-2">{{ __('press_jobs.proof') }}</h2>
            <x-form.date name="proof_on" :label="$f('proof_on')" :value="$v('proof_on')" /><x-form.text name="proof_by" :label="$f('proof_by')" :value="$v('proof_by')" maxlength="100" />
        </section>@endunless
        <button type="submit" class="btn-primary !py-3 text-base">{{ __($new ? 'press_jobs.save' : 'ui.save') }}</button>
    </form>
</x-layouts.panel>
