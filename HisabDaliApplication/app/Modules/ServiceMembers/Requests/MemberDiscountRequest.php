<?php

namespace App\Modules\ServiceMembers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceMembers\Support\MemberSettings;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\Providers;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;

/** M81.16 The percent a provider takes off the labour for members; empty is none. Added by hand (batch 48). */
class MemberDiscountRequest extends FormRequest
{
    private ?Provider $provider = null;

    public function authorize(): bool
    {
        abort_if($this->provider() === null, 404);

        return true;
    }

    protected function numericFields(): array
    {
        return ['member_percent'];
    }

    public function rules(): array
    {
        return ['member_percent' => ['nullable', ...FieldRules::percent(), 'max:'.MemberSettings::get('percent_max')]];
    }

    public function provider(): ?Provider
    {
        return $this->provider ??= Providers::of(CurrentBusiness::get());
    }

    /** Hundredths of a percent; null for none. */
    public function bp(): ?int
    {
        return ($bp = (int) round((float) $this->input('member_percent') * 100)) > 0 ? $bp : null;
    }

    public function attributes(): array
    {
        return ['member_percent' => __('service_members.panel.percent')];
    }
}
