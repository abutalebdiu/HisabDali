<?php

namespace App\Modules\CropPhotos\Support;

use RuntimeException;

/** Something refused about a look at a plant; the words are lang crop_photos.errors.<reason>. Added by hand (batch 25). */
final class CropPhotoException extends RuntimeException
{
    /** @param array<string, string> $values */
    public function __construct(public readonly string $reason, public readonly array $values = [], public readonly string $field = 'photos')
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return (string) __('crop_photos.errors.'.$this->reason, $this->values);
    }
}
