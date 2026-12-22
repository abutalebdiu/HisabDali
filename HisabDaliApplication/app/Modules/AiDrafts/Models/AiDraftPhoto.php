<?php

namespace App\Modules\AiDrafts\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M36.03 One photo (page) an AI draft was read from. The file is encrypted;
 * write and read it only through App\Modules\AiDrafts\Support\DraftPhotos.
 * Added by hand (batch 11).
 */
class AiDraftPhoto extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'ai_draft_photos';

    protected $fillable = [];

    protected $hidden = ['file_path', 'sha256'];

    protected $attributes = ['page' => 1, 'size_bytes' => 0, 'width' => 0, 'height' => 0];

    protected function casts(): array
    {
        return ['page' => 'integer', 'size_bytes' => 'integer', 'width' => 'integer', 'height' => 'integer', 'purged_at' => 'datetime'];
    }

    public function draft(): BelongsTo
    {
        return $this->belongsTo(AiDraft::class, 'ai_draft_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScopes();
    }

    /** All businesses: for the nightly clean-up. */
    public static function everywhere(): Builder
    {
        return static::query()->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'ai_draft_photo';
    }

    public function auditLabel(): string
    {
        return __('ai_photos.page', ['n' => (string) $this->page]);
    }
}
