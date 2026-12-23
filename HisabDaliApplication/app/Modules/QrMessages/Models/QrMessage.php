<?php

namespace App\Modules\QrMessages\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Support\QrSubjects;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M35.04 One message from the page behind a QR code and what followed.
 * Written only by App\Modules\QrMessages\Support\QrMessages.
 *
 *     open ◀─▶ closed ─(12 months)─▶ gone
 *
 * person() and network_hash are for HisabDali alone: never load them for a
 * page, a copy or an audit row of the business. The sender's page and the
 * admin have no business open: withoutGlobalScope('business'). Added by hand
 * (batch 23).
 */
class QrMessage extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    public const OPEN = 'open';

    public const CLOSED = 'closed';

    protected $table = 'qr_messages';

    protected $guarded = ['*'];

    protected $hidden = ['token_hash', 'user_id', 'network_hash'];

    protected $attributes = ['state' => self::OPEN];

    protected function casts(): array
    {
        return ['happened_on' => 'date:Y-m-d', 'last_at' => 'datetime', 'closed_at' => 'datetime', 'last_no' => 'integer', 'owner_unread' => 'integer', 'sender_unread' => 'integer'];
    }

    public function code(): BelongsTo
    {
        return $this->belongsTo(QrCode::class, 'qr_code_id')->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(QrMessageLine::class)->withoutGlobalScope('business')->orderBy('line_no');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(QrMessageReport::class)->withoutGlobalScope('business')->orderByDesc('created_at')->orderByDesc('id');
    }

    /** The sender's account when they were signed in: HisabDali only. */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Not looked at by the business yet come first. */
    public function scopeNewFirst(Builder $query): Builder
    {
        return $query->orderByRaw('(owner_unread > 0) DESC')->orderByDesc('last_at')->orderByDesc('id');
    }

    /** About the record of this code, whichever sticker was scanned. */
    public function scopeAbout(Builder $query, QrCode $code): Builder
    {
        return $query->where('kind', $code->kind)->where('subject_id', $code->subject_id);
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    public function topicLabel(?string $locale = null): string
    {
        return (string) __('qr_messages.topics.'.$this->topic, [], $locale);
    }

    /** May the signed-in person open the record's own page? Its name is on the public page anyway. */
    public function recordUrl(): ?string
    {
        return $this->code !== null && QrSubjects::maySee($this->kind) ? QrSubjects::label(QrSubjects::of($this->code))['url'] : null;
    }

    public function auditType(): string
    {
        return 'qr_message';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
