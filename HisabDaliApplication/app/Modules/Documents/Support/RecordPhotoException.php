<?php

namespace App\Modules\Documents\Support;

use App\Support\Display;
use RuntimeException;

/** A photo that cannot be put on its record, with the words for the person (lang record_photos.errors.*). Added by hand (batch 50). */
class RecordPhotoException extends RuntimeException
{
    /** @param array<string, int|string> $with */
    public function __construct(public readonly string $why, public readonly array $with = [], public readonly string $field = 'photos')
    {
        parent::__construct('record_photos.'.$why);
    }

    public function userMessage(): string
    {
        return (string) __('record_photos.errors.'.$this->why, array_map(fn ($v) => is_int($v) ? Display::number($v) : $v, $this->with));
    }
}
