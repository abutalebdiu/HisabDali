<?php

namespace App\Modules\UsedPhones\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M63.04 The proof of who sold a used phone, only when the shop keeps one.
 * nid reads and writes as plain text and is encrypted in the table (config
 * sensitive_fields); the picture is an encrypted file. Whole only behind
 * commerce.phone_shop.used_paper.view; written by Support\SellerPapers only.
 * Added by hand (batch 38).
 */
class UsedPhonePaper extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    protected $table = 'used_phone_papers';

    protected $guarded = ['*'];

    protected $hidden = ['nid_enc', 'photo_path'];

    protected function casts(): array
    {
        return ['told_at' => 'datetime', 'bought_on' => 'date:Y-m-d'];
    }

    public function phone(): BelongsTo
    {
        return $this->belongsTo(UsedPhone::class, 'used_phone_id')->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'used_phone_paper';
    }

    /** Never whose. */
    public function auditLabel(): string
    {
        return (string) __('used_papers.title', [], 'bn');
    }
}
