<?php

namespace App\Modules\MessMeals\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M54.02 Meals of one member on one day, own and of guests, in hundredths. Written by MessMeals\Support\Meals only. Added by hand (batch 33). */
class MessMeal extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'mess_meals';

    protected $guarded = ['*'];

    protected $attributes = ['breakfast' => 0, 'lunch' => 0, 'dinner' => 0, 'guest_breakfast' => 0, 'guest_lunch' => 0, 'guest_dinner' => 0, 'by_self' => false];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'breakfast' => 'integer', 'lunch' => 'integer', 'dinner' => 'integer', 'guest_breakfast' => 'integer', 'guest_lunch' => 'integer', 'guest_dinner' => 'integer', 'by_self' => 'boolean'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(MessMember::class)->withoutGlobalScope('business');
    }

    /** @return array{own: array<string, int>, guest: array<string, int>} */
    public function kinds(): array
    {
        $out = ['own' => [], 'guest' => []];

        foreach (Mess::MEALS as $kind) {
            $out['own'][$kind] = (int) $this->{$kind};
            $out['guest'][$kind] = (int) $this->{'guest_'.$kind};
        }

        return $out;
    }
}
