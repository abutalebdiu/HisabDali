<?php

namespace App\Modules\AiDrafts\Support;

use RuntimeException;

/**
 * A draft that cannot be started, saved or closed now. code is a key of
 * ai_drafts.messages (or "service" with the service's own message); errors
 * holds field path => key of ai_drafts.errors when fields stop the save.
 */
class DraftException extends RuntimeException
{
    public function __construct(
        public readonly string $key,
        public readonly array $errors = [],
        public readonly ?string $text = null,
        public readonly array $params = [],
    ) {
        parent::__construct($key);
    }

    public function userMessage(): string
    {
        return $this->text ?? __('ai_drafts.messages.'.$this->key, $this->params);
    }
}
