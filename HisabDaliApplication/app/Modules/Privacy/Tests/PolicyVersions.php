<?php

namespace App\Modules\Privacy\Tests;

use App\Modules\Policies\Models\PolicyDocument;

/** Tests: a published version of a policy, the one before it made old. Added by hand (batch 49). */
trait PolicyVersions
{
    /** @param array<string, mixed> $more */
    protected function publish(string $type, string $version, array $more = []): PolicyDocument
    {
        PolicyDocument::query()->live()->where('doc_type', $type)->get()->each(fn (PolicyDocument $old) => $old->forceFill(['status' => PolicyDocument::SUPERSEDED, 'superseded_at' => now()])->save());
        $doc = new PolicyDocument;
        $doc->forceFill($more + [
            'doc_type' => $type, 'version' => $version, 'title_bn' => 'নীতি '.$type, 'title_en' => 'Policy '.$type, 'body_bn' => "## ১. শুরু\n\nলেখা **মোটা** ".$version, 'body_en' => "## 1. Begin\n\nText **bold** ".$version,
            'change_summary_bn' => $version === '1.0' ? null : 'SMS সেবার নাম যোগ হলো', 'change_summary_en' => $version === '1.0' ? null : 'The SMS service was added',
            'status' => PolicyDocument::PUBLISHED, 'published_at' => now(),
        ])->save();

        return $doc;
    }
}
