<?php

namespace App\Support\Site;

/**
 * Fixed content for the public website (MS1a part 1). Business types follow
 * the presets in Plan/06 §2. The website goes live only after every service is
 * built, so every type is shown as available (owner decision, 13 December
 * 2026). Since batch 49 the pages read the types through
 * App\Modules\BusinessTypes\Support\BusinessTypeCatalog, where an admin may
 * have changed them; this list is what the table is filled from.
 */
class SiteContent
{
    /** @return list<array{code: string, icon: string, bn: string, en: string}> */
    public static function businessTypes(): array
    {
        $types = [
            ['farm', '🌾', 'কৃষি / খামার', 'Farm'],
            ['retail', '🏪', 'সাধারণ দোকান', 'Retail shop'],
            ['supplier', '🚚', 'সাপ্লায়ার / পাইকারি', 'Supplier / Wholesale'],
            ['transport', '🛺', 'পরিবহন (সিএনজি, অটো, ট্রাক, বাস)', 'Transport (CNG, auto, truck, bus)'],
            ['salon', '💇', 'সেলুন / বিউটি পার্লার', 'Salon / Beauty parlour'],
            ['laundry', '👕', 'লন্ড্রি / ড্রাই ক্লিনিং', 'Laundry / Dry cleaning'],
            ['travel', '✈️', 'ট্রাভেল এজেন্সি / হজ্জ / উমরাহ', 'Travel agency / Hajj / Umrah'],
            ['construction', '🏗️', 'নির্মাণ ঠিকাদার', 'Construction contractor'],
            ['printing', '🖨️', 'প্রিন্টিং প্রেস', 'Printing press'],
            ['freelancer', '💻', 'ফ্রিল্যান্সার / আইটি এজেন্সি', 'Freelancer / IT agency'],
            ['garage', '🚗', 'গ্যারেজ / ওয়ার্কশপ', 'Garage / Workshop'],
            ['mosque', '🕌', 'মসজিদ', 'Mosque'],
            ['cooperative', '🤝', 'সমবায় / সমিতি', 'Cooperative / Association'],
            ['apartment', '🏢', 'ফ্ল্যাট মালিক সমিতি', 'Apartment owners\' association'],
            ['club', '🎗️', 'ক্লাব / এনজিও / ট্রাস্ট', 'Club / NGO / Trust'],
            ['personal', '👤', 'ব্যক্তিগত হিসাব', 'Personal finance'],
            ['family', '👨‍👩‍👧', 'পারিবারিক বাজেট', 'Family budget'],
            ['mess', '🍛', 'মেস', 'Mess'],
            ['landlord', '🏠', 'বাড়িওয়ালা / ভাড়া', 'Landlord / Property rental'],
            ['assistant', '🗂️', 'ব্যক্তিগত সহকারী', 'Personal assistant'],
            ['poultry', '🐔', 'পোল্ট্রি খামার', 'Poultry farm'],
            ['dairy', '🐄', 'ডেইরি খামার', 'Dairy farm'],
            ['fish', '🐟', 'মাছ চাষ / হ্যাচারি', 'Fish farm / Hatchery'],
            ['cattle', '🐂', 'গরু মোটাতাজাকরণ', 'Cattle fattening'],
            ['feed', '💊', 'ফিড / পশু ওষুধের দোকান', 'Feed / Vet medicine shop'],
            ['ricemill', '🏭', 'রাইস মিল / কোল্ড স্টোরেজ', 'Rice mill / Cold storage'],
            ['clothing', '🧵', 'কাপড় / টেইলারিং', 'Clothing / Tailoring'],
            ['electronics', '📱', 'মোবাইল / ইলেকট্রনিক্স', 'Mobile / Electronics'],
            ['repair', '🔧', 'মেরামত ও হোম সার্ভিস', 'Repair and home service'],
            ['hardware', '🔩', 'হার্ডওয়্যার / নির্মাণ সামগ্রী', 'Hardware / Building materials'],
            ['mfs_agent', '📲', 'মোবাইল ব্যাংকিং এজেন্ট', 'Mobile banking agent'],
            ['books', '📚', 'বই / স্টেশনারি', 'Books / Stationery'],
            ['pharmacy', '⚕️', 'ফার্মেসি / ওষুধের দোকান', 'Pharmacy'],
            ['bakery', '🍰', 'বেকারি / মিষ্টি', 'Bakery / Sweets'],
            ['catering', '🍽️', 'ক্যাটারিং / ডেকোরেটর / কমিউনিটি সেন্টার', 'Catering / Decorator / Community centre'],
            ['hotel', '🏨', 'হোটেল / গেস্ট হাউস / রিসোর্ট', 'Hotel / Guest house / Resort'],
            ['restaurant', '🍲', 'রেস্টুরেন্ট / খাবারের হোটেল', 'Restaurant / Food hotel'],
            ['factory', '⚙️', 'ছোট কারখানা', 'Small factory'],
            ['furniture', '🪑', 'ফার্নিচার কারখানা', 'Furniture workshop'],
            ['brick', '🧱', 'ইটভাটা', 'Brick kiln'],
            ['school', '🏫', 'স্কুল / মাদ্রাসা', 'School / Madrasa'],
            ['coaching', '📝', 'কোচিং সেন্টার', 'Coaching centre'],
            ['tutor', '🧑‍🏫', 'প্রাইভেট টিউটর', 'Private tutor'],
            ['doctor', '🩺', 'ডাক্তারের চেম্বার', 'Doctor\'s chamber'],
            ['diagnostic', '🧪', 'ডায়াগনস্টিক সেন্টার', 'Diagnostic centre'],
            ['vet', '🐾', 'পশু চিকিৎসা ক্লিনিক', 'Vet clinic'],
        ];

        return array_map(fn (array $t) => [
            'code' => $t[0], 'icon' => $t[1], 'bn' => $t[2], 'en' => $t[3],
        ], $types);
    }

    /** The business type's name in the page language. */
    public static function label(array $type): string
    {
        return app()->getLocale() === 'bn' ? $type['bn'] : $type['en'];
    }
}
