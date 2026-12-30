<?php

namespace App\Support\Access;

/**
 * The seven platform roles of R1, the farm expert of batch 25 (M27), and the admin permission keys each one
 * holds (SRS Part 1 §2.4; FR-M24.01-07: no new platform roles in R1).
 * An admin with several roles holds every key of each (FR-M02.03-R03).
 *
 * MS1a covers the admin pages built so far. Each admin page adds its keys
 * here when it is built.
 */
class PlatformRoles
{
    public const ROLES = ['super', 'operations', 'support', 'content', 'rollout', 'finance', 'verification', 'agronomist'];

    /**
     * key => [label bn, label en, roles that hold it]
     *
     * @return array<string, array{0: string, 1: string, 2: list<string>}>
     */
    private static function rows(): array
    {
        return [
            // Admin users and roles, authenticator reset (M24.01): Super only.
            'admin.admin_user.view' => ['অ্যাডমিন দেখা', 'View admins', ['super']],
            'admin.admin_user.create' => ['অ্যাডমিন যোগ', 'Add admins', ['super']],
            'admin.admin_user.update' => ['অ্যাডমিনের ভূমিকা বদল, authenticator রিসেট', 'Change admin roles, reset authenticator', ['super']],
            'admin.admin_user.delete' => ['অ্যাডমিন বন্ধ', 'Stop admins', ['super']],
            // Platform settings, shop rules among them (M24.01, M19.09).
            'admin.settings.view' => ['প্ল্যাটফর্ম সেটিংস দেখা', 'View platform settings', ['super', 'operations', 'rollout', 'finance']],
            'admin.settings.update' => ['প্ল্যাটফর্ম সেটিংস বদল', 'Change platform settings', ['super']],
            // Users and businesses (M24.02).
            'admin.user.view' => ['ব্যবহারকারী দেখা', 'View users', ['super', 'operations', 'support']],
            'admin.user.update' => ['ব্যবহারকারী লক, আনলক, সাইন আউট', 'Lock, unlock, sign out users', ['super', 'operations']],
            // OI-55 default: Support may see a full number after a fresh code, with a reason; audited.
            'admin.user.reveal_mobile' => ['পুরো মোবাইল নম্বর দেখা', 'See a full mobile number', ['super', 'operations', 'support']],
            'admin.business.view' => ['ব্যবসা দেখা', 'View businesses', ['super', 'operations', 'support']],
            'admin.business.update' => ['ব্যবসা স্থগিত বা চালু', 'Suspend or restore businesses', ['super', 'operations']],
            // OI-17 default: nobody sees business books (no role holds this key).
            'admin.business.view_books' => ['ব্যবসার হিসাবের খাতা দেখা', 'See business books', []],
            // Master data: units and the rest (M24.03, M04).
            'admin.master_data.view' => ['মাস্টার ডাটা দেখা', 'View master data', ['super', 'operations', 'support', 'content']],
            'admin.master_data.create' => ['মাস্টার ডাটা যোগ', 'Add master data', ['super', 'content']],
            'admin.master_data.update' => ['মাস্টার ডাটা বদল', 'Edit master data', ['super', 'content']],
            'admin.master_data.delete' => ['মাস্টার ডাটা মুছে ফেলা', 'Delete master data', ['super', 'content']],
            // Locations (M24.03, M03.05).
            'admin.location.view' => ['লোকেশন দেখা', 'View locations', ['super', 'operations', 'support']],
            'admin.location.update' => ['লোকেশন যোগ ও বদল', 'Add and edit locations', ['super', 'operations']],
            'admin.location.import' => ['লোকেশনের তালিকা ফাইল থেকে আনা', 'Import locations from a file', ['super', 'operations']],
            'admin.village.approve' => ['গ্রামের প্রস্তাব অনুমোদন', 'Approve village proposals', ['super', 'operations', 'verification']],
            // Business types, modules and rollout (M31, M24.10).
            'admin.business_type.update' => ['ব্যবসার ধরন ও প্রিসেট বদল', 'Edit business types and presets', ['super', 'rollout']],
            'admin.module.update' => ['মডিউল ও রোলআউট বদল', 'Change modules and rollout', ['super', 'rollout']],
            // Content (M22.03, M24.04, M01.07).
            'admin.content.update' => ['নোটিফিকেশন, নীতিমালা ও সাহায্য লেখা', 'Edit notifications, policies and help', ['super', 'content']],
            // Fees: plans, add-ons, invoices and payments (M32.01 to M32.03, M32.09, M32.10, M24.11, batch 10).
            'admin.billing.view' => ['ফি, প্ল্যান ও ইনভয়েস দেখা', 'View fees, plans and invoices', ['super', 'operations', 'rollout', 'finance']],
            'admin.billing.update' => ['ফি-র সেটিং, প্ল্যান ও ট্রায়াল বদল', 'Change fee settings, plans and trials', ['super', 'finance']],
            'admin.billing.invoice' => ['ইনভয়েস করা, বাতিল করা ও টাকা যাচাই', 'Make and cancel invoices, check payments', ['super', 'finance']],
            // Seller verification, licences and product rules (M24.05, batch 10).
            'admin.seller.view' => ['বিক্রেতা ও লাইসেন্স দেখা', 'View sellers and licences', ['super', 'operations', 'verification']],
            'admin.seller.approve' => ['বিক্রেতা ও লাইসেন্স যাচাই', 'Verify sellers and licences', ['super', 'verification']],
            'admin.moderation.view' => ['নিষিদ্ধ পণ্যের তালিকা দেখা', 'View blocked products', ['super', 'content', 'verification']],
            'admin.moderation.update' => ['নিষিদ্ধ পণ্যের তালিকা বদল', 'Edit blocked products', ['super', 'content', 'verification']],
            // Online products waiting for the admin (M15.12) and the shop's front page (M16.01, M24.06), batch 12.
            'admin.listing.view' => ['অনলাইনের পণ্য দেখা', 'View online products', ['super', 'operations', 'verification', 'content']],
            'admin.listing.approve' => ['অনলাইনের পণ্য যাচাই, বন্ধ ও চালু', 'Check, stop and restore online products', ['super', 'verification']],
            // Vehicles and big machines (M15.14, batch 17): kinds, brands and rules; the listing fee is money.
            'admin.big_listing.view' => ['গাড়ি ও বড় যন্ত্রের ধরন, ব্র্যান্ড ও ফি দেখা', 'View kinds, brands and fees of vehicles', ['super', 'operations', 'content', 'finance']],
            'admin.big_listing.update' => ['গাড়ি ও বড় যন্ত্রের ধরন, ব্র্যান্ড ও নিয়ম বদল', 'Change kinds, brands and rules of vehicles', ['super', 'operations', 'content']],
            'admin.big_listing.collect' => ['গাড়ি ও বড় যন্ত্রের লিস্টিং ফি যাচাই', 'Check listing fees of vehicles', ['super', 'finance']],
            // Products in front (M21.03, batch 18): the money is checked by finance.
            // Offers and coupons (M21.01, M21.02, batch 18); a coupon of HisabDali is HisabDali's money.
            'admin.promotion.view' => ['অফার, কুপন ও মেলা দেখা', 'View offers, coupons and fairs', ['super', 'operations', 'content', 'finance', 'support']],
            'admin.promotion.create' => ['মেলা খোলা', 'Open fairs', ['super', 'operations', 'content']],
            'admin.promotion.update' => ['মেলা বদল, বিক্রেতার অফার বা কুপন কারণ লিখে বন্ধ করা', 'Change fairs, stop offers and coupons of sellers with a reason', ['super', 'operations', 'content']],
            'admin.promotion.delete' => ['মেলা মোছা', 'Delete fairs', ['super', 'operations']],
            'admin.promotion.spend' => ['HisabDali-র নিজের কুপন খোলা', 'Open HisabDali\'s own coupons', ['super', 'finance']],
            'admin.featured.view' => ['সামনে রাখা পণ্য দেখা', 'View products in front', ['super', 'operations', 'content', 'finance']],
            'admin.featured.update' => ['পণ্য সামনে রাখা ও থামানো, দাম ও নিয়ম বদল', 'Put products in front, stop them, change prices and rules', ['super', 'operations']],
            'admin.featured.decide' => ['সামনে রাখার টাকা যাচাই', 'Check payments for products in front', ['super', 'finance']],
            'admin.shop_front.view' => ['দোকানের ব্যানার ও হোম পাতা দেখা', 'View shop banners and front pages', ['super', 'operations', 'content']],
            'admin.shop_front.update' => ['দোকানের ব্যানার ও হোম পাতা বদল', 'Change shop banners and front pages', ['super', 'content']],
            // Which goods go which way, and orders finished without the buyer's code (M19.01, M19.02, batch 14).
            'admin.delivery.view' => ['Delivery-র নিয়ম আর কোড ছাড়া অর্ডার দেখা', 'View delivery rules and orders without a code', ['super', 'operations', 'verification']],
            'admin.delivery.update' => ['পণ্যের ধরন অনুযায়ী delivery-র নিয়ম বদল', 'Change delivery rules by kind of goods', ['super', 'operations']],
            // Numbers that may not pay at the door (M18.10, batch 14).
            'admin.cod_block.view' => ['হাতে টাকা দেওয়া বন্ধ নম্বর দেখা', 'View numbers stopped from paying at the door', ['super', 'operations']],
            'admin.cod_block.update' => ['নম্বর বন্ধ করা বা চালু করা', 'Stop a number or let it through', ['super', 'operations']],
            // Commission: rules and settings, what sellers owe, their payments and invoices (M18.02, .05, .09, .12, batch 14).
            'admin.commission.view' => ['Commission, বিক্রেতাদের বাকি ও ইনভয়েস দেখা', 'View commission, what sellers owe and invoices', ['super', 'operations', 'finance']],
            'admin.commission.update' => ['Commission-এর নিয়ম ও সেটিং বদল', 'Change commission rules and settings', ['super', 'finance']],
            'admin.commission.collect' => ['Commission-এর টাকা যাচাই, হিসাব ঠিক করা ও ইনভয়েস করা', 'Check commission payments, put accounts right, make invoices', ['super', 'finance']],
            // Every shop's online orders, late ones first (M17.07, batch 13). Only to look at.
            'admin.shop_order.view' => ['অনলাইন অর্ডার দেখা', 'View online orders', ['super', 'operations']],
            // What is told about online orders and in which words (M22.04, batch 15).
            'admin.order_message.view' => ['অর্ডারের বার্তা দেখা', 'View order messages', ['super', 'operations', 'content']],
            'admin.order_message.update' => ['অর্ডারের বার্তা ও SMS চালু, বন্ধ বা বদল', 'Switch and change order messages and SMS', ['super', 'operations']],
            // Messages to everybody in a place (M22.05, batch 18): one writes, another approves.
            'admin.area_message.view' => ['এলাকায় বার্তা দেখা', 'View messages to an area', ['super', 'operations', 'content', 'support']],
            'admin.area_message.write' => ['এলাকায় বার্তা লেখা', 'Write messages to an area', ['super', 'operations', 'content']],
            'admin.area_message.approve' => ['এলাকায় বার্তার অনুমোদন, থামানো ও নিয়ম বদল', 'Approve and stop messages to an area, change their rules', ['super', 'operations']],
            // Calling off an order that was not sent yet (M24.07), complaints (M20.01), batch 15.
            'admin.shop_order.cancel' => ['না পাঠানো অনলাইন অর্ডার বাতিল', 'Call off online orders not sent yet', ['super', 'operations']],
            // Personal ads (M80, batch 19): what was sent, taking one down; categories, fields, brands and models.
            'admin.ad.view' => ['ব্যক্তিগত বিজ্ঞাপন দেখা', 'View personal ads', ['super', 'operations', 'support', 'content', 'verification']],
            'admin.ad.update' => ['ব্যক্তিগত বিজ্ঞাপন কারণ লিখে নামানো', 'Take personal ads down with a reason', ['super', 'operations', 'verification']],
            // Batch 20 (M80.07, M80.08, M80.10, M80.11): deciding on ads and reports, hiding or shutting out a person, money of ads.
            'admin.ad.review' => ['ব্যক্তিগত বিজ্ঞাপন যাচাই করে চালু, ফেরত বা বাতিল; রিপোর্ট দেখা', 'Approve, send back or refuse personal ads; settle reports', ['super', 'operations', 'verification']],
            'admin.ad.sanction' => ['বিজ্ঞাপনদাতার বিজ্ঞাপন লুকানো বা তাঁকে বন্ধ করা, তুলে নেওয়া', 'Hide the ads of a person or shut them out of ads, and lift it', ['super', 'operations']],
            'admin.ad_order.view' => ['বিজ্ঞাপনের টাকার অর্ডার দেখা', 'View paid orders of ads', ['super', 'operations', 'finance']],
            'admin.ad_order.update' => ['বিজ্ঞাপনের টাকা মিলিয়ে অনুমোদন বা বাতিল', 'Approve or refuse payments of ads', ['super', 'finance']],
            // Batch 22: who somebody is (M80.13); the list of services, areas and price limits, and who may offer them (M81.01 to M81.03).
            'admin.identity.review' => ['মানুষের NID ও ছবি মিলিয়ে যাচাইকৃত চিহ্ন দেওয়া বা না দেওয়া', 'Look at NID and pictures and give or refuse the verified mark', ['super', 'verification']],
            'admin.service.view' => ['সেবার তালিকা, এলাকা ও দামের সীমা দেখা', 'View services, their areas and price limits', ['super', 'operations', 'content', 'support']],
            'admin.service.update' => ['সেবার তালিকা, এলাকা ও দামের সীমা বদল', 'Change services, their areas and price limits', ['super', 'operations']],
            'admin.service_provider.view' => ['সেবাদাতাদের তালিকা দেখা', 'View providers of services', ['super', 'operations', 'verification', 'support']],
            'admin.service_provider.decide' => ['সেবাদাতাকে চালু, থামানো বা বাতিল', 'Let a provider in, pause or refuse them', ['super', 'operations', 'verification']],
            // Batch 23: papers, skill and police clearance of a provider (M81.10); every booking and what is late (M81.15).
            'admin.service_provider.check' => ['সেবাদাতার কাগজ, দক্ষতা ও পুলিশ ক্লিয়ারেন্স যাচাই', 'Check papers, skill and police clearance of providers', ['super', 'verification']],
            'admin.service_booking.view' => ['সেবার সব বুকিং ও দেরি দেখা', 'View all service bookings and what is late', ['super', 'operations', 'support']],
            'admin.service_booking.act' => ['সেবার বুকিংয়ে ক্রেতা বা সেবাদাতাকে সাহায্য করা, বাতিল করা', 'Help with a service booking or cancel it', ['super', 'operations', 'support']],
            // Batch 24: ratings of services (M81.12), of sellers of personal ads (M80.15): hiding one is always with a reason.
            'admin.service_rating.view' => ['সেবার rating ও মান দেখা', 'View ratings and standing of services', ['super', 'operations', 'support', 'verification']],
            'admin.service_rating.moderate' => ['সেবার rating লুকানো, সেবাদাতাকে প্রশিক্ষণ বা বিরতিতে রাখা', 'Hide a rating, send a provider to training or pause them', ['super', 'operations', 'verification']],
            'admin.ad_rating.view' => ['বিজ্ঞাপনদাতার মতামত দেখা', 'View opinions about people who post ads', ['super', 'operations', 'support', 'content']],
            'admin.ad_rating.moderate' => ['বিজ্ঞাপনদাতার মতামত লুকানো', 'Hide an opinion about somebody who posts ads', ['super', 'operations', 'content']],
            // Batch 48 (M81.16, M80.18): members of HisabDali's services, accounts of offices, and safe deals between people; whether safe deals may be there at all only a super admin writes down.
            'admin.service_member.view' => ['সেবার সদস্য ও তাদের টাকা দেখা', 'View members of services and their money', ['super', 'operations', 'finance', 'support']],
            'admin.service_member.update' => ['সদস্যপদের দাম ঠিক করা, টাকা মেলানো', 'Set the price of a membership and check its payments', ['super', 'finance']],
            'admin.service_office.view' => ['অফিস ও প্রতিষ্ঠানের account দেখা', 'View accounts of offices and institutions', ['super', 'operations', 'verification', 'support']],
            'admin.service_office.update' => ['অফিস ও প্রতিষ্ঠানের account যাচাই, থামানো', 'Check and pause accounts of offices and institutions', ['super', 'operations', 'verification']],
            'admin.safe_deal.view' => ['নিরাপদ লেনদেন দেখা', 'View safe deals', ['super', 'operations', 'finance', 'support']],
            'admin.safe_deal.decide' => ['নিরাপদ লেনদেনের অভিযোগের সিদ্ধান্ত', 'Decide a disagreement about a safe deal', ['super', 'operations']],
            'admin.safe_deal.pay' => ['নিরাপদ লেনদেনের টাকা বিক্রেতাকে পাঠানো লেখা', 'Write down money of safe deals sent to sellers', ['super', 'finance']],
            'admin.safe_deal.update' => ['আইনজীবীর মত লিখে নিরাপদ লেনদেন চালু বা বন্ধ করা', 'Write down the legal opinion and open or shut safe deals', ['super']],
            // Batch 25 (M27): entries about diseases and pests; whoever wrote one never checks it. Questions of farmers.
            'admin.farm_knowledge.view' => ['কৃষি তথ্যভান্ডার দেখা', 'View farm knowledge', ['super', 'content', 'agronomist']],
            'admin.farm_knowledge.update' => ['কৃষি তথ্য লেখা ও বদল', 'Write and change farm knowledge', ['super', 'content', 'agronomist']],
            'admin.farm_knowledge.approve' => ['কৃষি তথ্য যাচাই করে প্রকাশ, তুলে নেওয়া', 'Check and publish farm knowledge, take it down', ['super', 'agronomist']],
            'admin.farm_case.view' => ['কৃষকের পাঠানো প্রশ্ন দেখা', 'View questions of farmers', ['super', 'agronomist']],
            'admin.farm_case.answer' => ['কৃষকের প্রশ্নের উত্তর দেওয়া', 'Answer questions of farmers', ['super', 'agronomist']],
            // Batch 25 (M28, M29): the weather service and the price of the markets.
            'admin.weather.view' => ['আবহাওয়ার সংযোগ ও নিয়ম দেখা', 'View the weather connection and rules', ['super', 'operations', 'content']],
            'admin.weather.update' => ['আবহাওয়ার সংযোগ ও নিয়ম বদল', 'Change the weather connection and rules', ['super', 'operations']],
            'admin.market_price.view' => ['বাজার দর ও হাটের তালিকা দেখা', 'View market prices and markets', ['super', 'operations', 'content', 'support']],
            'admin.market_price.update' => ['হাট ও বাজার দর যোগ, বদল, ফাইল থেকে তোলা', 'Add and change markets and prices, import a file', ['super', 'operations', 'content']],
            'admin.market_price.approve' => ['কৃষকের জানানো দাম যাচাই', 'Check prices reported by people', ['super', 'operations', 'content']],
            // Batch 30 (M49.03): loans of an association to its members, shut until a legal check is written down.
            'admin.coop_loan.view' => ['সমিতির ঋণ অংশ কার জন্য চালু তা দেখা', 'View which associations may give loans', ['super', 'operations', 'support']],
            'admin.coop_loan.update' => ['আইনি যাচাই লিখে সমিতির ঋণ অংশ চালু বা বন্ধ করা', 'Write down the legal check and open or shut loans of associations', ['super']],
            // Batch 37 (M61.04): advances of licensed lenders against sacks in a cold storage, shut until the papers are written down.
            'admin.sack_advance.view' => ['বস্তার বিপরীতে অগ্রিম কার জন্য চালু তা দেখা', 'View for whom advances against sacks are open', ['super', 'operations', 'support']],
            'admin.sack_advance.update' => ['কাগজ দেখে বস্তার বিপরীতে অগ্রিম চালু বা বন্ধ করা', 'Write down the papers and open or shut advances against sacks', ['super']],
            // Batch 41 (M69.03): number and picture of identity papers of hotel guests, shut until a lawyer's opinion is written down.
            'admin.hotel_paper.view' => ['হোটেলের অতিথির পরিচয়পত্র রাখা চালু আছে কি না দেখা', 'View whether hotels may keep identity papers of guests', ['super', 'operations', 'support']],
            'admin.hotel_paper.update' => ['আইনজীবীর মত লিখে অতিথির পরিচয়পত্র রাখা চালু বা বন্ধ করা', 'Write down the legal opinion and open or shut keeping identity papers of guests', ['super']],
            'admin.chamber_patient.view' => ['চেম্বারে রোগীর নাম রাখা চালু আছে কি না দেখা', 'View whether chambers may keep names of patients', ['super', 'operations', 'support']],
            'admin.chamber_patient.update' => ['আইনজীবীর মত লিখে চেম্বারে রোগীর নাম রাখা চালু বা বন্ধ করা', 'Write down the legal opinion and open or shut keeping names of patients', ['super']],
            'admin.referral_fee.view' => ['রেফার করা ডাক্তারের টাকার হিসাব চালু আছে কি না দেখা', 'View whether money of referring doctors may be reckoned', ['super', 'operations', 'support']],
            'admin.referral_fee.update' => ['আইনজীবীর মত লিখে রেফার করা ডাক্তারের টাকার হিসাব চালু বা বন্ধ করা', 'Write down the legal opinion and open or shut money of referring doctors', ['super']],
            // Batch 31 (M51.02): foreign grants of a club, NGO or trust, shut until a legal check is written down.
            'admin.club_foreign.view' => ['বিদেশি অনুদানের অংশ চালু আছে কি না দেখা', 'View whether foreign grants are open', ['super', 'operations', 'support']],
            'admin.club_foreign.update' => ['আইনি যাচাই লিখে বিদেশি অনুদানের অংশ চালু বা বন্ধ করা', 'Write down the legal check and open or shut foreign grants', ['super']],
            // What people write from the contact page and the service pages (batch 20).
            'admin.site_message.view' => ['ওয়েবসাইট থেকে আসা মেসেজ ও সেবার অনুরোধ দেখা', 'View messages and service requests from the website', ['super', 'operations', 'support']],
            'admin.site_message.update' => ['ওয়েবসাইটের মেসেজ ও সেবার অনুরোধের অবস্থা বদল', 'Work on messages and service requests from the website', ['super', 'operations', 'support']],
            'admin.ad_setup.view' => ['বিজ্ঞাপনের ক্যাটাগরি, ঘর, ব্র্যান্ড ও মডেল দেখা', 'View categories, fields, brands and models of ads', ['super', 'operations', 'support', 'content', 'verification']],
            'admin.ad_setup.create' => ['বিজ্ঞাপনের ক্যাটাগরি, ঘর, ব্র্যান্ড ও মডেল যোগ', 'Add categories, fields, brands and models of ads', ['super', 'operations', 'content']],
            'admin.ad_setup.update' => ['বিজ্ঞাপনের ক্যাটাগরি, ঘর, ব্র্যান্ড ও মডেল বদল', 'Change categories, fields, brands and models of ads', ['super', 'operations', 'content']],
            'admin.ad_setup.delete' => ['বিজ্ঞাপনের ক্যাটাগরি, ঘর, ব্র্যান্ড ও মডেল মোছা', 'Delete categories, fields, brands and models of ads', ['super', 'content']],
            'admin.complaint.view' => ['অভিযোগ দেখা', 'View complaints', ['super', 'operations', 'support']],
            'admin.complaint.answer' => ['অভিযোগের উত্তর ও সিদ্ধান্ত', 'Answer and decide complaints', ['super', 'operations', 'support']],
            // Disputes (M20.02, batch 16): goods back or nothing, and money back, are two rights.
            'admin.dispute.view' => ['বিরোধ দেখা', 'View disputes', ['super', 'operations', 'support', 'finance']],
            'admin.dispute.decide' => ['বিরোধ শুরু করা, পণ্য ফেরতের সিদ্ধান্ত', 'Start disputes, decide that goods go back or nothing does', ['super', 'operations', 'support']],
            'admin.dispute.money' => ['বিরোধে টাকা ফেরতের সিদ্ধান্ত', 'Decide in disputes that money goes back', ['super', 'operations', 'finance']],
            // Reviews (M20.03, batch 17): hiding one is always with a reason everybody reads.
            'admin.review.view' => ['রিভিউ দেখা', 'View reviews', ['super', 'operations', 'support']],
            'admin.review.decide' => ['রিভিউ রাখা বা কারণ লিখে লুকানো', 'Keep reviews or hide them with a reason', ['super', 'operations', 'support']],
            // Messages of buyers and sellers that were reported (M20.04), batch 17.
            'admin.shop_chat.view' => ['জানানো মেসেজ পড়া', 'Read reported messages', ['super', 'operations', 'support']],
            'admin.shop_chat.decide' => ['মেসেজের অভিযোগের সিদ্ধান্ত, মেসেজ বন্ধ করা', 'Decide on reported messages, stop messages', ['super', 'operations', 'support']],
            // Couriers who keep sellers' money too long (M18.07, batch 16).
            'admin.cod_remit.view' => ['কুরিয়ারের কাছে বিক্রেতাদের টাকা দেখা', 'View sellers\' money with couriers', ['super', 'operations', 'finance']],
            // Courier companies, and all deliveries at a glance (M19.04, M24.09, batch 17).
            'admin.courier.view' => ['কুরিয়ার কোম্পানি আর সব ডেলিভারির হিসাব দেখা', 'View courier companies and all deliveries', ['super', 'operations', 'support', 'finance']],
            'admin.courier.update' => ['কুরিয়ার কোম্পানি, দাম আর এলাকা বদল', 'Change courier companies, their prices and areas', ['super', 'operations']],
            // Delivery agents: who they are, zones, limits, papers (M19.05, batch 17).
            'admin.agent.view' => ['Delivery agent দেখা', 'View delivery agents', ['super', 'operations', 'support', 'finance']],
            'admin.agent.decide' => ['Delivery agent অনুমোদন, থামানো ও সীমা ঠিক করা', 'Approve and stop delivery agents, set their limits', ['super', 'operations']],
            // Money paid online and the gateways (M18.03, M18.04, batch 15).
            'admin.online_payment.view' => ['অনলাইন পেমেন্ট দেখা', 'View online payments', ['super', 'operations', 'finance']],
            'admin.online_payment.settle' => ['অনলাইনের টাকা বিক্রেতাকে পাঠানো ও ক্রেতাকে ফেরত লেখা', 'Settle online money: to sellers and back to buyers', ['super', 'finance']],
            // Sending sellers their money (M18.08, M18.11) and the gateway's statements (M18.06), batch 16.
            'admin.seller_payout.view' => ['বিক্রেতাকে টাকা পাঠানো দেখা', 'View payouts to sellers', ['super', 'operations', 'finance']],
            'admin.seller_payout.settle' => ['বিক্রেতাকে টাকা পাঠানোর অনুমোদন, লেখা ও অ্যাকাউন্ট যাচাই', 'Approve and write payouts, check sellers\' accounts', ['super', 'finance']],
            'admin.seller_payout.update' => ['টাকা পাঠানোর নিয়ম বদল', 'Change the payout rules', ['super']],
            'admin.gateway_statement.settle' => ['গেটওয়ের হিসাবের সাথে মেলানো', 'Check against the gateway\'s statements', ['super', 'finance']],
            'admin.payment_gateway.update' => ['পেমেন্ট গেটওয়ের key ও চালু-বন্ধ', 'Payment gateway keys and switches', ['super']],
            // The security test before real money (M26.09, batch 16).
            'admin.payment_security.view' => ['পেমেন্টের নিরাপত্তা পরীক্ষা দেখা', 'View the payment security test', ['super', 'finance']],
            'admin.payment_security.update' => ['পেমেন্টের নিরাপত্তা পরীক্ষা চালানো ও সই', 'Run and sign the payment security test', ['super']],
            // The security review before the shop opens to everybody (M26.05, batch 18).
            'admin.launch_review.view' => ['খোলার আগের নিরাপত্তা পরীক্ষা দেখা', 'View the security review before launch', ['super', 'operations']],
            'admin.launch_review.update' => ['খোলার আগের পরীক্ষা চালানো, বিষয় ও সমস্যা লেখা', 'Work on the security review and its findings', ['super', 'operations']],
            'admin.launch_review.sign' => ['খোলার আগের পরীক্ষায় সই, দোকান খোলা ও বন্ধ', 'Sign the security review, open and close the shop', ['super']],
            // Money and monitoring.
            'admin.code_sms.update' => ['SMS কোডের সীমা বদল', 'Change the limits of codes by SMS', ['super']],
            'admin.sms.view' => ['SMS খরচ দেখা', 'View SMS use and cost', ['super', 'operations', 'finance']],
            'admin.audit.view' => ['অডিট লগ দেখা', 'View the audit log', ['super', 'operations']],
            // QR codes and their public pages (M35.02, batch 18).
            'admin.qr.view' => ['QR কোড খুঁজে দেখা', 'Look up QR codes', ['super', 'operations', 'support']],
            'admin.qr.stop' => ['QR কোড কারণ লিখে বন্ধ করা', 'Stop QR codes with a reason', ['super', 'operations', 'support']],
            'admin.report.view' => ['লোকেশন অনুযায়ী প্ল্যাটফর্ম রিপোর্ট', 'Platform report by location', ['super', 'operations', 'rollout', 'finance']],
        ];
    }

    /** @return array<string, string> role key => label in the page language */
    public static function labels(?string $locale = null): array
    {
        $bn = ($locale ?? app()->getLocale()) !== 'en';

        $labels = [
            'super' => ['সুপার অ্যাডমিন', 'Super admin'],
            'operations' => ['অপারেশনস', 'Operations'],
            'support' => ['সাপোর্ট', 'Support'],
            'content' => ['কনটেন্ট', 'Content'],
            'rollout' => ['রোলআউট', 'Rollout'],
            'finance' => ['ফাইন্যান্স', 'Finance'],
            'verification' => ['যাচাই', 'Verification'],
        ];

        return array_map(fn (array $l) => $bn ? $l[0] : $l[1], $labels);
    }

    /** Every admin key with its label in the page language. */
    public static function keys(?string $locale = null): array
    {
        $i = ($locale ?? app()->getLocale()) === 'en' ? 1 : 0;

        return array_map(fn (array $row) => $row[$i], self::rows());
    }

    /** Keys held by someone with these roles. */
    public static function keysFor(array $roles): array
    {
        $roles = array_intersect($roles, self::ROLES);

        return array_keys(array_filter(self::rows(), fn (array $row) => array_intersect($roles, $row[2]) !== []));
    }

    /** Roles that hold a key, for the "who can do this" list. */
    public static function rolesFor(string $key): array
    {
        return self::rows()[$key][2] ?? [];
    }
}
