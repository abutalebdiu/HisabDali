<?php

namespace App\Modules\OnlinePayments\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M18.03 One way to pay online as the admin set it up; the keys are encrypted and never shown again. Written only by Gateways. Added by hand (batch 15). */
class PaymentGateway extends Model
{
    use HasUuids;

    protected $table = 'payment_gateways';

    protected $guarded = ['*'];

    protected $hidden = ['credentials'];

    protected $attributes = ['enabled' => false, 'sandbox' => true, 'holds_money' => false, 'min_paisa' => 1000, 'max_paisa' => 0, 'fee_bp' => 0, 'seller_pays_fee' => false,
        'fees_enabled' => false, 'refunds_by_api' => false, 'refunds_auto' => false, 'settle_mode' => 'provider'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean', 'sandbox' => 'boolean', 'credentials' => 'encrypted:array', 'agreement_on' => 'date:Y-m-d', 'holds_money' => 'boolean',
            'min_paisa' => 'integer', 'max_paisa' => 'integer', 'fee_bp' => 'integer', 'seller_pays_fee' => 'boolean',
            'fees_enabled' => 'boolean', 'refunds_by_api' => 'boolean', 'refunds_auto' => 'boolean', 'legal_on' => 'date:Y-m-d',
        ];
    }

    public function secret(string $field): string
    {
        return (string) (((array) $this->credentials)[$field] ?? '');
    }

    public function label(): string
    {
        return (string) __('site.checkout.payments.'.$this->key.'.title');
    }

    public function auditType(): string
    {
        return 'payment_gateway';
    }

    public function auditLabel(): string
    {
        return (string) $this->key;
    }
}
