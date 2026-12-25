<?php

namespace App\Modules\Tenants\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M55.01 NID, pictures and who to call of a tenant, one row for a person.
 * nid and emergency_mobile read and write as plain text and are encrypted in
 * the table (config sensitive_fields), as are name and relation of who to
 * call; the pictures are encrypted files. Read only behind
 * home.rent.tenant.papers; written by Support\TenantPapers only. Added by
 * hand (batch 33).
 */
class TenantPaper extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    /** Kind of picture => column with its path. */
    public const PICTURES = ['photo' => 'photo_path', 'nid_front' => 'nid_front_path', 'nid_back' => 'nid_back_path'];

    protected $table = 'rent_tenant_papers';

    protected $guarded = ['*'];

    protected $hidden = ['photo_path', 'nid_front_path', 'nid_back_path'];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    /** Who to call. @return array{name: ?string, relation: ?string} */
    public function contact(): array
    {
        return array_intersect_key((array) json_decode((string) $this->data, true), ['name' => 1, 'relation' => 1]) + ['name' => null, 'relation' => null];
    }

    public function has(string $picture): bool
    {
        return filled($this->getAttribute(self::PICTURES[$picture]));
    }

    public function isEmpty(): bool
    {
        return blank($this->nid_last4) && blank($this->emergency_mobile_last4) && blank($this->data) && array_filter(array_keys(self::PICTURES), fn (string $p) => $this->has($p)) === [];
    }

    public function auditType(): string
    {
        return 'rent_tenant_paper';
    }

    /** Never whose. */
    public function auditLabel(): string
    {
        return (string) __('rent_papers.title', [], 'bn');
    }
}
