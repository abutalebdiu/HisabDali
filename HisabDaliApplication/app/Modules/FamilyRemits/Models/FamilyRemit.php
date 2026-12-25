<?php

namespace App\Modules\FamilyRemits\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Family\Models\FamilyMember;
use App\Modules\Parties\Models\Party;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M53.04 What the family knows of one entry of money from abroad. The taka is
 * in the books; everything else private is in the encrypted "data". Written
 * by Support\Remits only. Added by hand (batch 33).
 */
class FamilyRemit extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    public const WAYS = ['bank', 'wallet', 'exchange', 'hand'];

    /** What is in the encrypted data; sums in paisa, the foreign ones as text ("1200.50"). purposes: [{name, paisa}]. */
    public const CONTENT = ['country', 'way', 'by_whom', 'currency', 'foreign_sum', 'fee', 'incentive_paisa', 'purposes'];

    protected $table = 'family_remits';

    protected $guarded = ['*'];

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(FamilyMember::class, 'member_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id')->withoutGlobalScope('business');
    }

    /** @return array<string, mixed> */
    public function content(): array
    {
        return (array) json_decode((string) $this->data, true);
    }

    public function said(string $key): mixed
    {
        return $this->content()[$key] ?? null;
    }

    /** @return list<array{name: string, paisa: int}> */
    public function purposes(): array
    {
        return array_values((array) $this->said('purposes'));
    }

    public function way(): ?string
    {
        return in_array($this->said('way'), self::WAYS, true) ? $this->said('way') : null;
    }

    /** The sender's name, or null while nobody said who it was. */
    public function sender(): ?string
    {
        return $this->member?->name ?? $this->party?->name;
    }

    /** One key for sums by sender. */
    public function senderKey(): string
    {
        return $this->member_id !== null ? 'm:'.$this->member_id : ($this->party_id !== null ? 'p:'.$this->party_id : '');
    }

    public function auditType(): string
    {
        return 'family_remit';
    }

    public function auditLabel(): string
    {
        return (string) $this->voucher?->number;
    }
}
