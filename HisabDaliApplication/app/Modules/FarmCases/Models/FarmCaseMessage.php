<?php

namespace App\Modules\FarmCases\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M27.04 One message of a question; kind note is among experts and never shown to the farmer. Added by hand (batch 25). */
class FarmCaseMessage extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const FARMER = 'farmer';

    public const EXPERT = 'expert';

    public const QUESTION = 'question';

    public const REPLY = 'reply';

    public const ANSWER = 'answer';

    public const ASK_BACK = 'ask_back';

    public const NOTE = 'note';

    protected $table = 'farm_case_messages';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['no' => 'integer', 'created_at' => 'datetime'];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(FarmCaseEntry::class)->orderBy('position');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(FarmCasePhoto::class)->orderBy('created_at')->orderBy('id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
