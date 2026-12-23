<?php

namespace App\Modules\ServiceProviders\Models;

use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M81.10 One picture a provider sent: the face of one technician or the front
 * of a shop, police clearance, the trade licence. Written only by
 * ProviderChecks; the file only through ProviderPictures.
 *
 *     waiting ─admin─▶ passed ─a newer one passed─▶ replaced
 *        ├─────admin─▶ refused
 *        └─taken back, or sent again─▶ replaced
 *
 * The number is encrypted in the table and goes with the picture. Added by
 * hand (batch 23).
 */
class ProviderPaper extends Model
{
    use EncryptsSensitive;
    use HasUuids;

    public const FACE = 'face';

    public const FRONT = 'front';

    public const POLICE = 'police';

    public const TRADE = 'trade';

    public const KINDS = [self::FACE, self::FRONT, self::POLICE, self::TRADE];

    /** The two that buyers may see. */
    public const PHOTOS = [self::FACE, self::FRONT];

    public const WAITING = 'waiting';

    public const PASSED = 'passed';

    public const REFUSED = 'refused';

    public const REPLACED = 'replaced';

    /** Why an admin refuses; words: service_provider_checks.reasons. */
    public const REASONS = ['unreadable', 'other_person', 'not_this', 'old', 'other'];

    protected $table = 'service_provider_papers';

    protected $guarded = ['*'];

    protected $hidden = ['file_path'];

    protected $attributes = ['state' => self::WAITING];

    protected function casts(): array
    {
        return ['issued_on' => 'date:Y-m-d', 'sent_at' => 'datetime', 'decided_at' => 'datetime', 'purge_on' => 'date:Y-m-d', 'asked_at' => 'datetime'];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'service_provider_id');
    }
}
