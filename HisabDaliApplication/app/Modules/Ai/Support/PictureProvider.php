<?php

namespace App\Modules\Ai\Support;

/**
 * A provider adapter that can also read pictures (M36.03, batch 11). Added
 * by hand. The pictures come in $opts['pictures'] of complete():
 *
 *     list of ['mime' => 'image/jpeg', 'bytes' => '…raw bytes…']
 *
 * They belong to the last user message. An adapter without this interface,
 * or whose takesPictures() is false, never gets one: the gateway answers
 * "pictures_off" before anything is counted or sent.
 */
interface PictureProvider extends AiProvider
{
    public function takesPictures(): bool;
}
