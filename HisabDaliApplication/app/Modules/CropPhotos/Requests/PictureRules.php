<?php

namespace App\Modules\CropPhotos\Requests;

use App\Modules\FarmCases\Support\CaseSettings;
use App\Support\Display;
use Illuminate\Http\UploadedFile;

/** Pictures of plants in a form: kinds, size and words, the same for a look and a question. Added by hand (batch 25). */
trait PictureRules
{
    /** @return array<string, list<mixed>> */
    protected function pictureRules(int $most, bool $required): array
    {
        $side = (int) CaseSettings::get('photo_max_side');

        return [
            'photos' => [$required ? 'required' : 'nullable', 'array', 'max:'.$most],
            'photos.*' => ['file', 'mimes:'.implode(',', (array) CaseSettings::get('photo_mimes')), 'max:'.(int) CaseSettings::get('photo_kb'), 'dimensions:max_width='.$side.',max_height='.$side],
        ];
    }

    /** @return array<string, string> */
    protected function pictureMessages(int $most): array
    {
        $big = __('crop_photos.errors.too_big', ['mb' => Display::number((string) round((int) CaseSettings::get('photo_kb') / 1024))]);

        return [
            'photos.required' => __('crop_photos.errors.required'), 'photos.max' => __('crop_photos.errors.too_many', ['count' => Display::number($most)]),
            'photos.*.mimes' => __('crop_photos.errors.kind'), 'photos.*.file' => __('crop_photos.errors.kind'),
            'photos.*.max' => $big, 'photos.*.uploaded' => $big, 'photos.*.dimensions' => $big,
        ];
    }

    /** @return list<UploadedFile> */
    public function pictures(): array
    {
        return array_values(array_filter((array) $this->file('photos', []), fn ($f) => $f instanceof UploadedFile));
    }
}
