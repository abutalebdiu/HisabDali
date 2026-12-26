{{-- M59.01, M59.03 Inches or centimetres for all lengths of a form, how to measure with the source, and the small sum while typing. Added by hand (batch 36). --}}
@php use App\Modules\FatCattle\Support\FatSettings; @endphp
<div class="space-y-2 text-sm">
    <div class="flex flex-wrap items-center gap-2" role="radiogroup" aria-label="{{ __('fat_weights.fields.unit') }}"><span class="font-medium">{{ __('fat_weights.fields.unit') }}:</span>@foreach (['inch', 'cm'] as $u)<label class="flex min-h-11 items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="unit" value="{{ $u }}" class="h-5 w-5" @checked(old('unit', $unit ?? 'inch') === $u)> {{ __('fat_weights.units.'.$u) }}</label>@endforeach</div>
    @include('fat_weights::partials.how_to')
</div>
@once
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const words = @json(__('fat_weights.about')), bn = {{ app()->getLocale() === 'bn' ? 'true' : 'false' }}, by = {{ (float) FatSettings::get('tape_by') }}, inch = {{ (float) FatSettings::get('inch') }};
            const read = (el) => parseFloat((el?.value ?? '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/,/g, '')) || 0;
            const show = () => document.querySelectorAll('[data-weigh]').forEach((box) => {
                const cm = document.querySelector('[name="unit"]:checked')?.value === 'cm', g = read(box.querySelector('[data-girth]')) / (cm ? inch : 1), l = read(box.querySelector('[data-length]')) / (cm ? inch : 1), out = box.querySelector('[data-kilos]');
                const kg = (Math.round(l * g * g / by * 10) / 10).toString();
                if (out) out.textContent = g > 0 && l > 0 ? words.replace(':n', bn ? kg.replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : kg) : '';
            });
            document.addEventListener('input', show); document.addEventListener('change', show); show();
        });
    </script>
@endonce
