<?php

namespace App\Support\Admin;

use App\Support\Access\Access;
use Illuminate\Support\Facades\Route;

/**
 * The admin panel's side menu (W-ADMIN, SRS Part 1 §4.2 groups). Built
 * pages link; the rest of each group is listed as "coming" so the admin
 * sees the whole map. Entries show only with their permission.
 */
class AdminMenu
{
    /** @return list<array{label: string, items: list<array{label: string, url: ?string, active: bool, icon: string}>}> */
    public static function groups(): array
    {
        $rows = [
            ['', [
                ['home', 'admin.home', null, 'home'],
            ]],
            ['users', [
                ['users', 'admin.users.index', 'admin.user.view', 'users'],
                ['businesses', 'admin.businesses.index', 'admin.business.view', 'shop'],
                // Batch 30: loans of associations to their members, opened after a legal check (M49.03).
                ['coop_loans', 'admin.coop_loans.index', 'admin.coop_loan.view', 'shield'],
                // Batch 37: advances of licensed lenders against sacks, opened after the papers were seen (M61.04).
                ['sack_advances', 'admin.sack_advances.index', 'admin.sack_advance.view', 'shield'],
                // Batch 41: identity papers of hotel guests, opened after a lawyer's opinion (M69.03).
                ['hotel_papers', 'admin.hotel_papers.index', 'admin.hotel_paper.view', 'shield'],
                ['chamber_patients', 'admin.chamber_patients.index', 'admin.chamber_patient.view', 'shield'],
                ['referral_fees', 'admin.referral_fees.index', 'admin.referral_fee.view', 'shield'],
                // Batch 31: foreign grants of clubs, NGOs and trusts, opened after a legal check (M51.02).
                ['club_foreign', 'admin.club_foreign.index', 'admin.club_foreign.view', 'shield'],
                // Batch 18: QR codes and their public pages (M35).
                ['qr_codes', 'admin.qr_codes.index', 'admin.qr.view', 'grid'],
                ['number_recovery', 'admin.number_recovery.index', 'admin.user.update', 'key'],
                ['devices', 'admin.devices.index', 'admin.user.view', 'phone'],
            ]],
            ['location', [
                ['locations', 'admin.locations.index', 'admin.location.view', 'pin'],
                ['location_imports', 'admin.location_imports.index', 'admin.location.import', 'arrow'],
                ['villages', 'admin.villages.index', 'admin.village.approve', 'check'],
            ]],
            ['master', [
                ['units', 'admin.units.index', 'admin.master_data.view', 'box'],
                ['unit_conversions', 'admin.unit_conversions.index', 'admin.master_data.view', 'arrow'],
                ['categories', 'admin.categories.index', 'admin.master_data.view', 'grid'],
                ['items', 'admin.crops.index', 'admin.master_data.view', 'tag'],
                ['default_heads', 'admin.default_heads.index', 'admin.master_data.view', 'grid'],
                ['activity_types', 'admin.activity_types.index', 'admin.master_data.view', 'tag'],
            ]],
            ['config', [
                ['shop_rules', 'admin.settings.shop', 'admin.settings.view', 'truck'],
                // Batch 26: who confirmed the method of zakat (M13.19).
                ['zakat', 'admin.zakat.settings', 'admin.settings.view', 'cog'],
                ['business_types', 'admin.business_types.index', 'admin.business_type.update', 'grid'],
                ['modules', 'admin.modules.index', 'admin.module.update', 'grid'],
                ['entity_types', 'admin.entity_types.index', 'admin.master_data.view', 'tag'],
                ['document_types', 'admin.document_types.index', 'admin.master_data.view', 'doc'],
                ['forms_preview', 'admin.forms.preview', 'admin.master_data.view', 'doc'],
                ['app_versions', 'admin.app_versions.index', 'admin.settings.view', 'grid'],
            ]],
            ['billing', [
                ['billing_overview', 'admin.billing_overview.index', 'admin.billing.view', 'chart'],
                ['platform_invoices', 'admin.platform_invoices.index', 'admin.billing.view', 'doc'],
                ['invoice_payments', 'admin.invoice_payments.index', 'admin.billing.view', 'cash'],
                ['business_subscriptions', 'admin.business_subscriptions.index', 'admin.billing.view', 'calendar'],
                ['billing_plans', 'admin.billing_plans.index', 'admin.billing.view', 'tag'],
                // Batch 11: price rules (M32.11), discounts (M32.13), AI credit (M32.07).
                ['billing_price_rules', 'admin.billing_price_rules.index', 'admin.billing.view', 'tag'],
                ['billing_discounts', 'admin.billing_discounts.edit', 'admin.billing.view', 'cash'],
                ['billing_meters', 'admin.billing_meters.index', 'admin.billing.view', 'plus'],
                ['ai_credits', 'admin.ai_credit_packs.index', 'admin.billing.view', 'sparkle'],
                ['billing_settings', 'admin.billing_settings.edit', 'admin.billing.view', 'cog'],
                // Batch 26: the rules of tax on salaries, for the payroll of businesses (M79.10).
                ['salary_tax_years', 'admin.salary_tax_years.index', 'admin.settings.view', 'doc'],
            ]],
            ['market', [
                ['sellers', 'admin.sellers.index', 'admin.seller.view', 'users'],
                ['seller_licences', 'admin.seller_licences.index', 'admin.seller.view', 'doc'],
                ['moderation_rules', 'admin.moderation_rules.index', 'admin.moderation.view', 'shield'],
                // Batch 12: online products to check (M15.12), banners of the shop (M16.01).
                ['listing_review', 'admin.listing_review.index', 'admin.listing.view', 'box'],
                // Batch 17: vehicles and big machines; fees, kinds, brands and rules are tabs there (M15.14).
                ['big_listings', 'admin.big_listing_fees.index', 'admin.big_listing.view', 'truck'],
                // Batch 18: products in front (M21.03).
                ['promotions', 'admin.promotions.index', 'admin.promotion.view', 'tag'],
                ['featured', 'admin.featured.index', 'admin.featured.view', 'sparkle'],
                // Batch 19: personal ads; categories, fields, brands, models and rules are tabs there (M80).
                ['ads', 'admin.ads.index', 'admin.ad.view', 'tag'],
                // Batch 20: money of ads and what it costs, also for the finance admin, who has no right to the ads (M80.10, M80.11).
                ['ad_orders', 'admin.ad_orders.index', 'admin.ad_order.view', 'cash'],
                // Batch 22: packages of ads (M80.12), who somebody is (M80.13), services and their providers (M81.01 to M81.03).
                ['ad_packages', 'admin.ad_packages.index', 'admin.ad_order.view', 'cash'],
                ['identity_checks', 'admin.identity_checks.index', 'admin.identity.review', 'shield'],
                ['services', 'admin.service_items.index', 'admin.service.view', 'cog'],
                ['service_providers', 'admin.service_providers.index', 'admin.service_provider.view', 'users'],
                // Batch 23: the board of bookings (M81.15).
                ['service_board', 'admin.service_board.index', 'admin.service_booking.view', 'calendar'],
                // Batch 24: ratings and standing of providers (M81.12), opinions about people who post ads (M80.15).
                ['service_ratings', 'admin.service_ratings.index', 'admin.service_rating.view', 'chat'],
                ['ad_ratings', 'admin.ad_ratings.index', 'admin.ad_rating.view', 'chat'],
                // Batch 48: members and offices (M81.16), safe deals between people and the opinion that opens them (M80.18).
                ['service_members', 'admin.service_members.index', 'admin.service_member.view', 'users'],
                ['service_offices', 'admin.service_offices.index', 'admin.service_office.view', 'home'],
                ['safe_deals', 'admin.safe_deals.index', 'admin.safe_deal.view', 'shield'],
                // Batch 13: every shop's online orders, the late ones first (M17.07); to look at only.
                ['shop_orders', 'admin.shop_orders.index', 'admin.shop_order.view', 'bag'],
                // Batch 15: complaints (M20.01).
                ['complaints', 'admin.complaints.index', 'admin.complaint.view', 'chat'],
                // Batch 16: disputes (M20.02).
                ['disputes', 'admin.disputes.index', 'admin.dispute.view', 'shield'],
                // Batch 17: reviews (M20.03).
                ['reviews', 'admin.reviews.index', 'admin.review.view', 'chat'],
                // Batch 17: reported messages of buyers and sellers (M20.04).
                ['shop_chats', 'admin.shop_chats.index', 'admin.shop_chat.view', 'chat'],
                // Batch 20: reported messages about personal ads (M80.06).
                ['ad_chats', 'admin.ad_chats.index', 'admin.shop_chat.view', 'chat'],
                // Batch 17: the rules of price offers (M16.05).
                ['price_offers', 'admin.price_offers.settings', 'admin.shop_order.view', 'tag'],
                // Batch 14: delivery by kind of goods (M19.01), orders finished without the buyer's code (M19.02).
                ['delivery_classes', 'admin.delivery_classes.index', 'admin.delivery.view', 'truck'],
                ['deliveries_no_code', 'admin.deliveries_no_code.index', 'admin.delivery.view', 'shield'],
                ['cod_blocks', 'admin.cod_blocks.index', 'admin.cod_block.view', 'shield'],
                // Batch 16: couriers who keep sellers' money too long (M18.07).
                ['cod_remits', 'admin.cod_remits.index', 'admin.cod_remit.view', 'truck'],
                // Batch 17: all deliveries at a glance (M24.09), courier companies (M19.04).
                ['delivery_desk', 'admin.delivery_desk.index', 'admin.courier.view', 'chart'],
                ['couriers', 'admin.couriers.index', 'admin.courier.view', 'truck'],
                // Batch 17: delivery agents (M19.05).
                ['delivery_agents', 'admin.delivery_agents.index', 'admin.agent.view', 'users'],
                // Batch 14: what sellers owe HisabDali; payments, invoices, rules and settings are tabs there (M18).
                ['seller_dues', 'admin.seller_dues.index', 'admin.commission.view', 'cash'],
                // Batch 16: reports of all online selling (M23.05).
                ['commerce_report', 'admin.commerce_report.index', 'admin.commission.view', 'chart'],
                // Batch 15: money paid online; gateways, sellers' money and refunds are tabs there (M18.03, M18.04).
                // Batch 16: all money of payments at a glance (M24.08).
                ['payment_desk', 'admin.payment_desk.index', 'admin.online_payment.view', 'chart'],
                ['online_payments', 'admin.online_payments.index', 'admin.online_payment.view', 'cash'],
                // Batch 16: the security test before real money (M26.09).
                ['payment_security', 'admin.payment_security.index', 'admin.payment_security.view', 'shield'],
                // Batch 18: the security review before the shop opens to everybody (M26.05).
                ['launch_review', 'admin.launch_review.index', 'admin.launch_review.view', 'shield'],
                // Batch 15: what is told about an order, how and in which words (M22.04).
                ['order_messages', 'admin.order_messages.index', 'admin.order_message.view', 'chat'],
                ['shop_banners', 'admin.shop_banners.index', 'admin.shop_front.view', 'sparkle'],
                // Batch 15: the words, sections, picks and questions of the front pages (M24.06).
                ['home_content', 'admin.home_content.index', 'admin.shop_front.view', 'home'],
                // Batch 17: saved products (M16.04).
                ['wishlists', 'admin.wishlists.index', 'admin.shop_front.view', 'tag'],
            ]],
            // Batch 25: farm knowledge and questions of farmers (M27), weather (M28), market prices (M29).
            ['farm', [
                ['farm_cases', 'admin.farm_cases.index', 'admin.farm_case.view', 'chat'],
                ['farm_knowledge', 'admin.farm_knowledge.index', 'admin.farm_knowledge.view', 'doc'],
                ['market_prices', 'admin.market_prices.index', 'admin.market_price.view', 'chart'],
                ['weather', 'admin.weather.index', 'admin.weather.view', 'calendar'],
            ]],
            ['content', [
                ['templates', 'admin.templates.index', 'admin.content.update', 'mail'],
                // Batch 18: messages to everybody in a place (M22.05).
                ['area_messages', 'admin.area_messages.index', 'admin.area_message.view', 'chat'],
                ['policies', 'admin.policies.index', 'admin.content.update', 'doc'],
                ['app_help', 'admin.app_help.index', 'admin.content.update', 'doc'],
                ['feedback', 'admin.feedback.index', 'admin.user.view', 'chat'],
                // Batch 20: the contact page and requests for a service.
                ['site_messages', 'admin.site_messages.index', 'admin.site_message.view', 'mail'],
            ]],
            ['monitoring', [
                ['sms', 'admin.sms_packs.index', 'admin.sms.view', 'chat'],
                ['report', 'admin.reports.index', 'admin.report.view', 'chart'],
                ['location_report', 'admin.location_report.index', 'admin.report.view', 'pin'],
                ['system_health', 'admin.system_health.index', 'admin.report.view', 'chart'],
                ['system_alerts', 'admin.system_alerts.index', 'admin.report.view', 'bell'],
                ['backups', 'admin.backup_runs.index', 'admin.audit.view', 'download'],
            ]],
            ['ai', [
                ['ai', 'admin.ai_usage.index', 'admin.settings.view', 'sparkle'],
                ['ai_quality', 'admin.ai_quality.index', 'admin.report.view', 'chart'],
                ['ai_review', 'admin.ai_review.index', 'admin.module.update', 'check'],
            ]],
            ['compliance', [
                ['audit', 'admin.audit_log.index', 'admin.audit.view', 'shield'],
                ['data_requests', 'admin.data_requests.index', 'admin.user.view', 'doc'],
                ['data_retention', 'admin.data_retention.index', 'admin.settings.view', 'shield'],
                ['data_exports', 'admin.data_exports.index', 'admin.user.view', 'download'],
                ['breaches', 'admin.breach_incidents.index', 'admin.user.view', 'shield'],
            ]],
            ['admins', [
                ['admin_users', 'admin.admins.index', 'admin.admin_user.view', 'key'],
            ]],
        ];

        $groups = [];

        foreach ($rows as [$group, $items]) {
            $out = [];

            foreach ($items as [$key, $route, $permission, $icon]) {
                if ($permission !== null && ! Access::allows($permission)) {
                    continue;
                }

                $built = $route !== null && Route::has($route);
                $base = $built ? preg_replace('/\.index$/', '', $route) : null;

                $out[] = [
                    'label' => __('admin.menu.'.$key),
                    'url' => $built ? route($route) : null,
                    'active' => $built && request()->routeIs($route, $base.'.*'),
                    'icon' => $icon,
                ];
            }

            if ($out !== []) {
                $groups[] = ['label' => $group === '' ? '' : __('admin.menu.group.'.$group), 'items' => $out];
            }
        }

        return $groups;
    }
}
