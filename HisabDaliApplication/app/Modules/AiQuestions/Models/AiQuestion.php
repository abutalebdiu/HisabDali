<?php

namespace App\Modules\AiQuestions\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M36.04 One question about the books; written only by Questions. Its answer is not kept. Added by hand (batch 16). */
class AiQuestion extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const GOOD = 'good';

    public const BAD = 'bad';

    protected $table = 'ai_questions';

    protected $guarded = ['*'];

    protected $attributes = ['args' => '{}'];

    protected function casts(): array
    {
        return ['args' => JsonObject::class, 'rated_at' => 'datetime'];
    }

    public function auditType(): string
    {
        return 'ai_question';
    }

    public function auditLabel(): string
    {
        return (string) ($this->tool ?? 'none');
    }
}
