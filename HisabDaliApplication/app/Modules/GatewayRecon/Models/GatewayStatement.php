<?php

namespace App\Modules\GatewayRecon\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M18.06 One statement of a payment company; written only by GatewayStatements. Added by hand (batch 16). */
class GatewayStatement extends Model
{
    use HasUuids;

    public const OPEN = 'open';

    public const CLOSED = 'closed';

    protected $table = 'gateway_statements';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::OPEN, 'left_out' => '[]'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'to_on' => 'date:Y-m-d', 'left_out' => 'array', 'sheet' => 'array', 'closed_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(GatewayStatementLine::class)->orderBy('row_no');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    public function gatewayLabel(): string
    {
        return (string) __('site.checkout.payments.'.$this->gateway.'.title');
    }

    public function auditType(): string
    {
        return 'gateway_statement';
    }

    public function auditLabel(): string
    {
        return $this->gateway.' '.$this->from_on?->toDateString().' '.$this->to_on?->toDateString();
    }
}
