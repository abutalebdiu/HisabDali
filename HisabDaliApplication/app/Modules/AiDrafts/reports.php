<?php

/*
 * M36.08 Registry declaration of the AI draft quality page (platform scope), so it is
 * listed among the platform reports. Added by hand in batch 7; the page itself is
 * AiQualityController (admin.ai_quality.index). Counts, rates and cost only — no
 * text, user or business (FR-M36.08-11). M36.08 has no business-side card: the SRS
 * gives businesses no permission on it.
 */

return [
    'module' => 'ai.assistant',
    'reports' => [
        [
            'key' => 'ai.assistant.quality',
            'doc_id' => null,
            'label_bn' => 'AI খসড়ার মান',
            'label_en' => 'AI draft quality',
            'description_bn' => 'কত AI খসড়া যেমন ছিল নিশ্চিত হলো, কত বদলাতে হলো, বাতিল বা ব্যর্থ হলো — ধরন, প্রম্পট সংস্করণ ও সপ্তাহ অনুযায়ী, নাম-ছাড়া',
            'description_en' => 'How many AI drafts were confirmed unchanged, changed, discarded or failed — by kind, prompt version and week, no names',
            'kind' => 'report',
            'scope' => 'platform',
            'group' => 'platform',
            'permission' => 'admin.report.view',
            'money_permission' => null,
            'export_permission' => 'admin.report.view',
            'formats' => ['csv'],
            'requires_modules' => [],
            'business_types' => [],
            'route_web' => 'admin.ai_quality.index',
            'api' => null,
            'offline' => 'none',
            'sort' => 110,
        ],
    ],
    'cards' => [],
];
