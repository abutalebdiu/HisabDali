<?php

namespace App\Modules\Sellers\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M15.01 One private file of a seller application (photo, NID front or
 * back, TIN, other). The file itself is encrypted; read it only through
 * App\Modules\Sellers\Support\SellerPapers. Added by hand (batch 10).
 */
class SellerPaper extends Model
{
    use HasUuids;

    public const ACTIVE = 'active';

    public const REPLACED = 'replaced';

    public const KINDS = ['photo', 'nid_front', 'nid_back', 'tin', 'other'];

    protected $table = 'seller_papers';

    protected $fillable = [];

    protected $hidden = ['file_path', 'sha256'];

    protected $attributes = ['status' => self::ACTIVE, 'size_bytes' => 0];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'replaced_at' => 'datetime', 'purged_at' => 'datetime'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(SellerProfile::class, 'seller_profile_id');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }

    public function kindLabel(): string
    {
        return __('sellers.papers.'.$this->kind);
    }

    public function auditType(): string
    {
        return 'seller_paper';
    }

    public function auditLabel(): string
    {
        return $this->kindLabel();
    }
}
