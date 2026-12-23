{{-- M81.01 Fields of one option. Needs $option. Added by hand (batch 22). --}}
@php use App\Modules\Ledger\Support\Money; $taka = fn (?int $paisa) => $paisa === null ? null : Money::toTaka($paisa); $w = __('service_catalog.option.fields'); $h = __('service_catalog.option.help'); @endphp
<div class="grid gap-4 sm:grid-cols-2">
    <x-form.text name="name_bn" :label="$w['name_bn']" :value="$option->name_bn" required maxlength="80" :help="$h['name_bn']" />
    <x-form.text name="name_en" :label="$w['name_en']" :value="$option->name_en" required maxlength="80" />
    <x-form.number name="min_price" :label="$w['min_price']" :value="$taka($option->min_paisa)" :help="$h['min_price']" />
    <x-form.number name="max_price" :label="$w['max_price']" :value="$taka($option->max_paisa)" :help="$h['max_price']" />
    <x-form.number name="suggest_price" :label="$w['suggest_price']" :value="$taka($option->suggest_paisa)" :help="$h['suggest_price']" />
    <x-form.select name="goods_list" :label="$w['goods_list']" :value="$option->goods_list === null ? null : ($option->goods_list ? 'yes' : 'no')" :options="['yes' => __('ui.yes'), 'no' => __('ui.no')]" :help="$h['goods_list']" />
    <x-form.number name="position" :label="$w['position']" :value="$option->position" :decimals="0" required />
    <x-form.checkbox name="is_active" :label="$w['is_active']" :checked="(bool) $option->is_active" :help="$h['is_active']" />
</div>
