{{-- M80.18 /admin/safe_deals/settings: the switch, the sums, the fee, which ads, and how long each waits. Needs $settings, $defaults, $missing, $open, $mains, $may. Added by hand (batch 48). --}}
@php
    use App\Modules\SafeDeals\Support\SafeDealSettings; use App\Support\Display; $w = fn (string $k, array $v = []) => __('safe_deals_admin.settings.'.$k, $v); $f = fn (string $k) => __('safe_deals_admin.settings.fields.'.$k);
    $start = fn (string $k) => $w('start', ['value' => Display::number($defaults[$k])]);
@endphp
<x-layouts.admin :title="$w('title')">
    @include('safe_deals::admin.nav', ['here' => 'settings'])
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }} @include('safe_deals::partials.on', ['on' => $open])</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ $w('intro') }}</p>
    @if ($missing !== [])
        <div class="mb-4 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900"><p class="font-medium">{{ $w('missing') }}</p><ul class="mt-1 list-disc pl-5">@foreach ($missing as $m)<li>{{ __('safe_deals_admin.missing.'.$m) }}</li>@endforeach</ul></div>
    @endif
    <form method="POST" action="{{ route('admin.safe_deals.settings.save') }}" class="card grid max-w-3xl gap-4 text-sm sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        <div class="sm:col-span-2"><x-form.checkbox name="on" :label="$f('on')" :checked="(bool) $settings['on']" :help="$w('help.on')" :disabled="! $may" /></div>
        <x-form.number name="min_taka" :label="$f('min_taka')" :value="$settings['min_taka']" :decimals="0" :help="$w('help.empty')" :disabled="! $may" />
        <x-form.number name="max_taka" :label="$f('max_taka')" :value="$settings['max_taka']" :decimals="0" :help="$w('help.empty')" :disabled="! $may" />
        <div class="sm:col-span-2"><x-form.checkbox name="verified" :label="$f('verified')" :checked="(bool) $settings['verified']" :disabled="! $may" /></div>
        <x-form.checkboxes name="out" :label="$f('out')" :options="$mains" :value="$settings['out']" :help="$w('help.out')" />
        <div class="sm:col-span-2 border-t border-gray-100 pt-3"><x-form.checkbox name="fee_on" :label="$f('fee_on')" :checked="(bool) $settings['fee_on']" :help="$w('help.fee')" :disabled="! $may" /></div>
        <x-form.number name="fee_percent" :label="$f('fee_percent')" :value="$settings['fee_bp'] === null ? null : $settings['fee_bp'] / 100" :decimals="2" :disabled="! $may" />
        <x-form.select name="fee_by" :label="$f('fee_by')" :options="$w('by')" :value="$settings['fee_by']" :disabled="! $may" />
        @foreach (array_keys(SafeDealSettings::RANGES) as $key)<x-form.number :name="$key" :label="$f($key)" :value="$settings[$key]" :decimals="0" :help="$start($key)" :disabled="! $may" required />@endforeach
        @if ($may)
            <div class="sm:col-span-2"><x-form.text name="change_reason" :label="$f('change_reason')" maxlength="200" required /></div>
            <div class="sm:col-span-2"><button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button></div>
        @endif
    </form>
</x-layouts.admin>
