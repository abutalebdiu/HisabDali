<?php

namespace App\Modules\Documents\Requests;

use App\Modules\Documents\Support\RecordPhotos;
use App\Support\Display;
use Illuminate\Http\UploadedFile;

/** Photos in the form of an entry: how many, which kinds, how big, and the words for a refusal, the same everywhere. Added by hand (batch 50). */
trait TakesRecordPhotos
{
    /** @return array<string, list<mixed>> */
    protected function recordPhotoRules(string $type, bool $required = false, ?int $most = null): array
    {
        return [
            'photos' => [$required ? 'required' : 'nullable', 'array', 'max:'.($most ?? RecordPhotos::most($type))],
            'photos.*' => $this->recordPhotoFile($type),
        ];
    }

    /** @return list<string> */
    protected function recordPhotoFile(string $type): array
    {
        return ['file', 'mimes:jpg,jpeg,png,webp'.(RecordPhotos::takesPdf($type) ? ',pdf' : ''), 'max:'.(int) RecordPhotos::get('max_kb')];
    }

    /** @return array<string, string> */
    protected function recordPhotoMessages(string $type, string $each = 'photos.*'): array
    {
        $big = __('record_photos.errors.too_big', ['mb' => Display::number((string) round((int) RecordPhotos::get('max_kb') / 1024))]);
        $kind = __(RecordPhotos::takesPdf($type) ? 'record_photos.errors.kind_pdf' : 'record_photos.errors.kind');

        return [
            'photos.required' => __('record_photos.errors.none'),
            'photos.array' => $kind,
            'photos.max' => __('record_photos.errors.too_many', ['max' => Display::number(RecordPhotos::most($type))]),
            $each.'.file' => $kind, $each.'.mimes' => $kind, $each.'.max' => $big, $each.'.uploaded' => $big,
        ];
    }

    /** @return list<UploadedFile> */
    public function photoFiles(): array
    {
        return array_values(array_filter((array) $this->file('photos', []), fn ($f) => $f instanceof UploadedFile));
    }

    /** For RecordPhotos::during(). @return list<array{file: UploadedFile}> */
    public function photos(): array
    {
        return array_map(fn (UploadedFile $f) => ['file' => $f], $this->photoFiles());
    }
}
