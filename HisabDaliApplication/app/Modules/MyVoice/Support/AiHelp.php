<?php

namespace App\Modules\MyVoice\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\AiDrafts\Support\AiDraftKeys;
use App\Modules\AiDrafts\Support\DraftKinds;
use App\Modules\Home\Support\HomeAi;
use App\Modules\Privacy\Support\Consents;
use App\Support\Access\Access;

/** M56.05 May the page offer "AI দিয়ে বুঝে নিন"? Only where the owner let AI read the book, the module is on, the person agreed and may write drafts (M36.02). Added by hand (batch 34). */
final class AiHelp
{
    public static function offered(Business $business, User $user): bool
    {
        return HomeAi::allowed($business) && DraftKinds::moduleOn($business) && Access::allows(AiDraftKeys::ENTRY_CREATE) && Consents::allowsAi($user) && DraftKinds::allowed($business) !== [];
    }
}
