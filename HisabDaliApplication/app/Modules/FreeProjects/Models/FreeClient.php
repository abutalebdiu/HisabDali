<?php

namespace App\Modules\FreeProjects\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\FreeProjects\Support\Fx;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M47.01 What M10 cannot hold of a client: e-mail, country, currency, a
 * foreign phone, the address for the invoice, the language of the papers.
 * The name and a mobile of Bangladesh stand with the party. Written by
 * Support\Clients. Added by hand (batch 29).
 */
class FreeClient extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'free_clients';

    protected $guarded = ['*'];

    protected $attributes = ['currency' => Fx::TAKA];

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    /** The row of a client; one not saved yet (taka, no address) when nothing was written. */
    public static function of(Party $party): self
    {
        return self::query()->withoutGlobalScope('business')->where('party_id', $party->getKey())->first()
            ?? (new self)->forceFill(['party_id' => $party->getKey(), 'business_id' => $party->business_id]);
    }

    /** Does he or she pay in the money of another country? */
    public function isForeign(): bool
    {
        return $this->currency !== Fx::TAKA;
    }

    /** Language of the papers: as chosen, else English for a foreign currency. */
    public function paperLang(): string
    {
        return in_array($this->paper_lang, ['bn', 'en'], true) ? $this->paper_lang : ($this->isForeign() ? 'en' : 'bn');
    }
}
