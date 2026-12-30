<?php

namespace App\Support\Access;

/**
 * Business permission keys (SRS Part 1 §2.3, M02.03). Each module declares
 * its keys; the role editor shows them grouped by module, and the template
 * roles get their starting set from here when a business is made.
 *
 * Keys look like module.thing.action. "Owner only" keys can never be given
 * to another role (FR-M02.03-06). The Owner always has every key of every
 * enabled module (FR-M02.03-03).
 *
 * MS1a: the catalogue covers the always-on modules. Each new module adds its
 * group here when it is built. Labels: [bn, en].
 */
class Permissions
{
    /** Role keys the system makes for every business (§2.1). */
    public const TEMPLATE_ROLES = ['manager', 'data_entry', 'viewer'];

    /**
     * module key => [label, module code, [permission key => [label, owner only]]]
     *
     * @return array<string, array{0: array{0: string, 1: string}, 1: string, 2: array<string, array{0: array{0: string, 1: string}, 1: bool}>}>
     */
    private static function rows(): array
    {
        return [
            'core.business' => [['ব্যবসা ও কর্মী', 'Business and staff'], 'M02', [
                'core.business.profile.view' => [['ব্যবসার তথ্য দেখা', 'View business details'], false],
                'core.business.profile.update' => [['ব্যবসার তথ্য বদল', 'Edit business details'], true],
                'core.business.settings.update' => [['ব্যবসার সেটিংস বদল', 'Change business settings'], true],
                'core.business.member.view' => [['কর্মী দেখা', 'View staff'], false],
                'core.business.member.create' => [['কর্মী যোগ (আমন্ত্রণ)', 'Add staff (invite)'], true],
                'core.business.member.update' => [['কর্মীর ভূমিকা বদল', 'Change a staff member\'s role'], true],
                'core.business.member.delete' => [['কর্মী বন্ধ বা বাদ দেওয়া', 'Stop or remove staff'], true],
                'core.business.role.view' => [['ভূমিকা দেখা', 'View roles'], false],
                'core.business.role.create' => [['ভূমিকা তৈরি', 'Create roles'], true],
                'core.business.role.update' => [['ভূমিকা বদল', 'Edit roles'], true],
                'core.business.role.delete' => [['ভূমিকা মুছে ফেলা', 'Delete roles'], true],
                'core.business.audit_log.view' => [['কে কী বদলেছে দেখা', 'View the change log'], false],
                // Batch 9: M12.08 print templates and letterhead.
                'core.business.print_template.view' => [['প্রিন্ট টেমপ্লেট দেখা', 'View print templates'], false],
                'core.business.print_template.create' => [['প্রিন্ট টেমপ্লেট যোগ করা', 'Add print templates'], false],
                'core.business.print_template.update' => [['প্রিন্ট টেমপ্লেট বদল (লোগো, প্যাড, মূল টেমপ্লেট)', 'Edit print templates (logo, letterhead, default)'], false],
                'core.business.print_template.delete' => [['প্রিন্ট টেমপ্লেট মুছে ফেলা', 'Delete print templates'], false],
                'core.registry.module.view' => [['কোন অংশ চালু আছে দেখা', 'See which parts are on'], false], // batch 49 (M31.03)
                'core.registry.module.update' => [['মডিউল চালু বা বন্ধ', 'Switch modules on or off'], true],
            ]],
            'core.party' => [['পার্টি ও বাকি', 'Parties and dues'], 'M10', [
                'core.party.party.view' => [['পার্টি দেখা', 'View parties'], false],
                'core.party.party.create' => [['পার্টি যোগ', 'Add parties'], false],
                'core.party.party.update' => [['পার্টি বদল', 'Edit parties'], false],
                'core.party.party.delete' => [['পার্টি মুছে ফেলা', 'Delete parties'], true],
                'core.party.party.link' => [['পার্টিকে অ্যাপ অ্যাকাউন্টের সাথে যুক্ত করা', 'Link parties to app accounts'], false],
                'core.ledger.dues.view' => [['পুরো বাকির তালিকা দেখা', 'View the full dues list'], false],
                'core.ledger.dues.export' => [['পাওনা-দেনার তালিকা প্রিন্ট বা Excel', 'Print or export the dues list'], false],
                'core.ledger.meter.view' => [['মিটার ও রিডিং দেখা', 'View meters and readings'], false],
                'core.ledger.meter.create' => [['মিটার যোগ করা', 'Add meters'], false],
                'core.ledger.meter.update' => [['মিটার বদল, বন্ধ ও রিডিং মোছা', 'Edit or switch off meters, delete a reading'], false],
                'core.ledger.meter.reading' => [['মিটার রিডিং লেখা', 'Record meter readings'], false],
                'core.ledger.meter.recharge' => [['প্রিপেইড মিটার রিচার্জ লেখা', 'Record prepaid recharges'], false],
                'core.ledger.ledger.export' => [['রেওয়ামিল ও খাতের হিসাব প্রিন্ট বা Excel', 'Print or export the trial balance and account statements'], false],
                'core.party.ledger.view' => [['পার্টির খাতা ও বাকির বয়স দেখা', 'View party ledger and dues age'], false],
                'core.party.credit_limit.approve' => [['বাকির সীমার বেশি বিক্রি অনুমোদন', 'Approve sales over the credit limit'], false],
                'core.party.reminder.create' => [['বাকির SMS পাঠানো', 'Send dues SMS'], false],
                'core.party.reminder.update' => [['বাকির রিমাইন্ডারের নিয়ম বদল', 'Change dues reminder rules'], true],
            ]],
            'core.sales' => [['বিক্রি', 'Sales'], 'M12', [
                'core.sales.sale.view' => [['বিক্রি দেখা', 'View sales'], false],
                'core.sales.sale.create' => [['বিক্রি লেখা', 'Record sales'], false],
                'core.sales.sale.reverse' => [['বিক্রি বাতিল (উল্টো এন্ট্রি)', 'Reverse a sale'], false],
                'core.sales.sale.export' => [['বিক্রির তালিকা প্রিন্ট বা Excel', 'Print or export sales'], false],
                'core.sales.collection.view' => [['টাকা আদায় দেখা', 'View collections'], false],
                'core.sales.collection.create' => [['টাকা আদায় লেখা', 'Record collections'], false],
                'core.sales.collection.reverse' => [['টাকা আদায় বাতিল', 'Reverse a collection'], false],
                'core.sales.collection.export' => [['আদায়ের তালিকা প্রিন্ট বা Excel', 'Print or export collections'], false],
                'core.sales.sale_return.create' => [['বিক্রি ফেরত লেখা', 'Record sale returns'], false],
                'core.sales.sale_return.reverse' => [['বিক্রি ফেরত বাতিল', 'Reverse a sale return'], false],
                'core.sales.memo.share' => [['মেমো শেয়ার (লিংক বা প্রিন্ট)', 'Share a memo (link or print)'], false],
                'core.sales.sale.confirm_ai' => [['AI-খসড়া থেকে বিক্রি নিশ্চিত', 'Confirm a sale from an AI draft'], false],
                'core.sales.collection.confirm_ai' => [['AI-খসড়া থেকে টাকা পাওয়া নিশ্চিত', 'Confirm a collection from an AI draft'], false],
                // Batch 9: M12.06 price lists, M12.07 quotations and sales orders, M12.09 delivery challans.
                'core.sales.price_list.view' => [['দামের তালিকা দেখা', 'View price lists'], false],
                'core.sales.price_list.create' => [['দামের তালিকা যোগ করা', 'Add price lists'], false],
                'core.sales.price_list.update' => [['দামের তালিকা, দর ও ক্রেতা বদল', 'Edit price lists, their rates and customers'], false],
                'core.sales.price_list.delete' => [['দামের তালিকা মুছে ফেলা', 'Delete price lists'], false],
                'core.sales.quotation.view' => [['কোটেশন ও বিক্রির অর্ডার দেখা', 'View quotations and sales orders'], false],
                'core.sales.quotation.create' => [['কোটেশন লেখা', 'Write quotations'], false],
                'core.sales.quotation.update' => [['কোটেশন বদল, গ্রহণ, অর্ডার ও বাতিল', 'Change, accept, order or cancel quotations'], false],
                'core.sales.quotation.send' => [['কোটেশন পাঠানো (প্রিন্ট, লিংক, SMS)', 'Send quotations (print, link, SMS)'], false],
                'core.sales.challan.view' => [['ডেলিভারি চালান দেখা', 'View delivery challans'], false],
                'core.sales.challan.create' => [['ডেলিভারি চালান বানানো', 'Make delivery challans'], false],
                'core.sales.challan.update' => [['চালান বদল, ডেলিভারি ও বাতিল', 'Change, deliver or cancel challans'], false],
            ]],
            // Batch 9: M14 Shop / POS (counter, receipt, barcode labels, outlets).
            'commerce.pos' => [['দোকান / POS', 'Shop / POS'], 'M14', [
                'commerce.pos.sale.create' => [['POS কাউন্টারে বিক্রি', 'Sell at the POS counter'], false],
                'commerce.pos.sale.view' => [['POS রসিদ দেখা ও প্রিন্ট', 'View and print POS receipts'], false],
                'commerce.pos.label.print' => [['বারকোড লেবেল প্রিন্ট', 'Print barcode labels'], false],
                'commerce.pos.outlet.view' => [['দোকান ও শাখা দেখা', 'View shops and branches'], false],
                'commerce.pos.outlet.create' => [['দোকান ও শাখা যোগ করা', 'Add shops and branches'], false],
                'commerce.pos.outlet.update' => [['দোকান ও শাখা বদল, কে বিক্রি করবে', 'Edit shops and branches, who sells there'], false],
                'commerce.pos.outlet.delete' => [['দোকান ও শাখা মুছে ফেলা', 'Delete shops and branches'], true],
                // Batch 10: M14.05 daily closing, M14.06 stock conflicts of offline bills.
                'commerce.pos.shift.view' => [['শিফট ও ক্যাশ মেলানো দেখা', 'View shifts and daily closing'], false],
                'commerce.pos.shift.open' => [['শিফট খোলা', 'Open a shift'], false],
                'commerce.pos.shift.close' => [['শিফট বন্ধ করা, ক্যাশ মেলানো', 'Close a shift and count the cash'], false],
                'commerce.pos.shift.reopen' => [['বন্ধ শিফট আবার খোলা, সব দোকানের শিফট দেখা', 'Reopen a closed shift, see the shifts of every shop'], false],
                'commerce.pos.stock_conflict.view' => [['অফলাইন বিলের মজুদের গরমিল দেখা', 'View stock conflicts of offline bills'], false],
                'commerce.pos.stock_conflict.update' => [['মজুদের গরমিল মেটানো', 'Settle stock conflicts'], false],
            ]],
            // Batch 10: seller verification, licences and the store page (M15.01 to M15.03).
            // Batch 36: a shop of feed and animal medicine (M60); its goods, purchases and sales keep the common keys.
            'commerce.feed_shop' => [['ফিড ও পশু ওষুধের দোকান', 'Feed and vet medicine shop'], 'M60', [
                'commerce.feed_shop.credit.view' => [['খামারির বাকি ও আদায়ের তারিখ দেখা', 'View credit to farmers and collection dates'], false],
                'commerce.feed_shop.credit.manage' => [['খামারি, ব্যাচ ও আদায়ের তারিখ লেখা', 'Record farmers, their batches and collection dates'], false],
                'commerce.feed_shop.company.view' => [['কোম্পানির দেনা, শর্ত ও টার্গেট দেখা', 'View dues, terms and targets of companies'], false],
                'commerce.feed_shop.company.manage' => [['কোম্পানির শর্ত, টার্গেট ও কমিশন লেখা', 'Record terms, targets and commission of companies'], false],
            ]],
            // Batch 37: a clothing shop and tailor (M62); goods, stock and sales keep the common keys. Whoever only sews sees the work and the measurements, no price and no mobile.
            'commerce.tailoring' => [['কাপড় ও টেইলারিং', 'Clothing and tailoring'], 'M62', [
                'commerce.tailoring.measure.view' => [['গ্রাহকের মাপ দেখা', 'View measurements of customers'], false],
                'commerce.tailoring.measure.manage' => [['গ্রাহকের মাপ লেখা ও বদল', 'Record and change measurements'], false],
                'commerce.tailoring.order.view' => [['দর্জির অর্ডার, দাম ও বাকি দেখা', 'View tailoring orders, prices and dues'], false],
                'commerce.tailoring.order.create' => [['দর্জির অর্ডার নেওয়া, অগ্রিম ও ডেলিভারি লেখা', 'Take tailoring orders, advances and deliveries'], false],
                'commerce.tailoring.order.manage' => [['দর্জির অর্ডার বদল, বাতিল ও দাম ঠিক করা', 'Change and cancel tailoring orders, set prices'], false],
                'commerce.tailoring.work.manage' => [['কাটা, সেলাই ও ট্রায়ালের ধাপ এগিয়ে নেওয়া', 'Move work through cutting, sewing and trial'], false],
                'commerce.tailoring.sms.manage' => [['কাপড় তৈরি হলে SMS-এর নিয়ম ঠিক করা', 'Set the SMS that says clothes are ready'], false],
                // Batch 38 (M62.04, M62.05): what a tailor earns is private; the season sets prices down for all.
                'commerce.tailoring.wage.view' => [['দর্জির মজুরি ও পাওনা দেখা', 'View wages of tailors and what they are owed'], false],
                'commerce.tailoring.wage.manage' => [['মজুরির হার ঠিক করা, মজুরি হিসাব ও দেওয়া', 'Set rates, reckon and pay wages of tailors'], false],
                'commerce.tailoring.season.manage' => [['ঈদ মৌসুম ও তার ছাড় ঠিক করা', 'Set the Eid season and its discounts'], false],
            ]],
            // Batch 38: a shop of phones and electronics (M63); goods, purchases, sales and stock keep the common keys. Whoever only repairs sees the work, no price and no mobile. The papers of who sold a used phone have a key of their own.
            'commerce.phone_shop' => [['মোবাইল ও ইলেকট্রনিক্সের দোকান', 'Mobile and electronics shop'], 'M63', [
                'commerce.phone_shop.serial.manage' => [['মালের IMEI বা সিরিয়াল লেখা ও ঠিক করা', 'Record and correct IMEI or serial numbers'], false],
                'commerce.phone_shop.warranty.view' => [['ওয়ারেন্টি ও সার্ভিস সেন্টারের কাজ দেখা', 'View warranties and work at service centres'], false],
                'commerce.phone_shop.warranty.manage' => [['ওয়ারেন্টির মাল নেওয়া, পাঠানো ও ফেরত দেওয়া', 'Take in, send and give back goods under warranty'], false],
                'commerce.phone_shop.repair.view' => [['মেরামতের টিকিট, দাম ও বাকি দেখা', 'View repair tickets, prices and dues'], false],
                'commerce.phone_shop.repair.create' => [['মেরামতের টিকিট, অগ্রিম ও ফেরত দেওয়া লেখা', 'Take repairs, advances and hand things back'], false],
                'commerce.phone_shop.repair.manage' => [['টিকিট বাতিল, দাম ও নিয়ম ঠিক করা', 'Call off tickets, set prices and rules'], false],
                'commerce.phone_shop.repair.work' => [['মেরামতের ধাপ ও লাগা পার্টস লেখা', 'Move repairs on and record parts used'], false],
                'commerce.phone_shop.sms.manage' => [['মেরামত শেষের SMS-এর নিয়ম ঠিক করা', 'Set the SMS that says a repair is ready'], false],
                'commerce.phone_shop.used.view' => [['পুরোনো ফোনের কেনা দাম ও লাভ দেখা', 'View buying prices and profit of used phones'], false],
                'commerce.phone_shop.used.manage' => [['পুরোনো ফোন কেনা ও বদল লেখা', 'Buy and exchange used phones'], false],
                'commerce.phone_shop.used_paper.view' => [['ফোন বিক্রেতার পরিচয়পত্রের তথ্য দেখা', 'View identity papers of who sold a used phone'], false],
                'commerce.phone_shop.plan.view' => [['কিস্তিতে বিক্রি ও বাকি কিস্তি দেখা', 'View sales by instalments and what is due'], false],
                'commerce.phone_shop.plan.manage' => [['কিস্তিতে বিক্রি করা, কিস্তি নেওয়া ও বদলানো', 'Sell by instalments, take and change instalments'], false],
            ]],
            // Batch 38: a shop of rod, cement and other building materials (M64); goods, purchases, sales and collections keep the common keys.
            'commerce.hardware' => [['হার্ডওয়্যার ও নির্মাণ সামগ্রী', 'Hardware and building materials'], 'M64', [
                'commerce.hardware.site.view' => [['সাইট ধরে মাল ও বাকি দেখা', 'View goods and dues by site'], false],
                'commerce.hardware.site.manage' => [['সাইট যোগ, বদল ও বন্ধ করা', 'Add, change and close sites'], false],
                'commerce.hardware.delivery.view' => [['সাইটে ডেলিভারি দেখা', 'View deliveries to sites'], false],
                'commerce.hardware.delivery.manage' => [['সাইটে ডেলিভারি ও গাড়ি ভাড়া লেখা', 'Record deliveries to sites and vehicle hire'], false],
                // Batch 39 (M64.04): a new price of a company; quotes for big orders (M64.05) keep the common keys of quotations.
                'commerce.hardware.price.manage' => [['কোম্পানির নতুন দাম লেখা ও বিক্রির দাম বদলানো', 'Record price changes of companies and set new selling prices'], false],
            ]],
            // Batch 39: an agent of bKash, Nagad and the like (M65): his own books only. The balances are the money in the shop: a key of their own.
            'commerce.mfs_agent' => [['মোবাইল ব্যাংকিং এজেন্ট', 'Mobile banking agent'], 'M65', [
                'commerce.mfs_agent.float.view' => [['ফ্লোট ও হাতের ক্যাশ দেখা', 'View floats and cash in hand'], false],
                'commerce.mfs_agent.float.manage' => [['ফ্লোট যোগ, কমার সীমা ও নিয়ম ঠিক করা', 'Add floats, set low limits and rules'], false],
                'commerce.mfs_agent.entry.create' => [['ক্যাশ ইন, ক্যাশ আউট ও রিচার্জ লেখা', 'Record cash in, cash out and recharge'], false],
                'commerce.mfs_agent.entry.manage' => [['ভুল লেখা বাতিল করা', 'Take back a wrong entry'], false],
                'commerce.mfs_agent.day.close' => [['দিনের শেষে মিলানো', 'Match the day at its end'], false],
                'commerce.mfs_agent.commission.view' => [['কমিশন ও আয় দেখা', 'View commission and what was earned'], false],
                'commerce.mfs_agent.commission.manage' => [['কমিশনের হার ঠিক করা ও পাওয়া কমিশন লেখা', 'Set commission rates and record what came'], false],
            ]],
            // Batch 39: a shop of books and stationery (M66); goods, purchases, sales, stock and collections keep the common keys.
            'commerce.book_shop' => [['বই ও স্টেশনারি', 'Books and stationery'], 'M66', [
                'commerce.book_shop.school.view' => [['স্কুলের বইয়ের তালিকা, অর্ডার ও বাকি দেখা', 'View book lists, orders and dues of schools'], false],
                'commerce.book_shop.school.manage' => [['স্কুলের তালিকা ও অর্ডার লেখা', 'Record book lists and orders of schools'], false],
                // Batch 40 (M66.04): the season at the start of the year; purchases and returns keep the common keys.
                'commerce.book_shop.season.view' => [['বছরের শুরুর মৌসুম ও প্রকাশককে ফেরতের হিসাব দেখা', 'View the season at the start of the year and returns to publishers'], false],
                'commerce.book_shop.season.manage' => [['মৌসুম ও প্রকাশকের ফেরতের শর্ত ঠিক করা', 'Set seasons and terms of return of publishers'], false],
            ]],
            // Batch 41: a small factory (M70); goods, purchases, stock and sales keep the common keys. What a product is made of is a secret of the factory.
            'commerce.factory' => [['ছোট কারখানা', 'Small factory'], 'M70', [
                'commerce.factory.bom.view' => [['কোন পণ্যে কী কাঁচামাল লাগে দেখা', 'View what materials a product needs'], false],
                'commerce.factory.bom.manage' => [['উপকরণের তালিকা লেখা ও বদলানো', 'Write and change lists of materials'], false],
                'commerce.factory.order.view' => [['উৎপাদন অর্ডার, তৈরি ও নষ্ট দেখা', 'View production orders, what was made and spoilt'], false],
                'commerce.factory.order.record' => [['উৎপাদন অর্ডার নেওয়া, কত তৈরি ও নষ্ট হলো লেখা', 'Write production orders, what was made and spoilt'], false],
                'commerce.factory.order.manage' => [['উৎপাদনের ভুল লেখা বাতিল ও অর্ডার বন্ধ করা', 'Take back wrong entries, close and call off orders'], false],
                // Batch 42 (M70.03 to M70.05). What somebody earns is private; what a product costs with wages is a secret of the factory.
                'commerce.factory.wage.view' => [['কারখানার মজুরি ও পাওনা দেখা', 'View wages of the factory and what is owed'], false],
                'commerce.factory.wage.manage' => [['মজুরির হার ঠিক করা, মজুরি হিসাব ও দেওয়া', 'Set rates, reckon and pay wages'], false],
                'commerce.factory.cost.view' => [['পণ্য ধরে পুরো উৎপাদন খরচ দেখা', 'View the whole cost of each product'], false],
                'commerce.factory.cost.record' => [['উৎপাদনের অন্যান্য খরচ লেখা', 'Record other costs of production'], false],
                'commerce.factory.buyer.view' => [['ক্রেতার অর্ডার, ডেলিভারি ও বাকি দেখা', 'View orders of buyers, deliveries and dues'], false],
                'commerce.factory.buyer.manage' => [['ক্রেতার অর্ডার নেওয়া, বদলানো ও মাল দেওয়া', 'Take and change orders of buyers, deliver goods'], false],
            ]],
            // Batch 42: a furniture workshop (M71); goods, purchases, stock, the counter and sales keep the common keys.
            'commerce.furniture' => [['ফার্নিচার কারখানা', 'Furniture workshop'], 'M71', [
                'commerce.furniture.order.view' => [['ফার্নিচারের কোটেশন ও অর্ডার দেখা', 'View quotes and orders of furniture'], false],
                'commerce.furniture.order.manage' => [['কোটেশন ও অর্ডার লেখা, কাজ এগোনো ও ডেলিভারি', 'Write quotes and orders, move the work on, deliver'], false],
                'commerce.furniture.money.view' => [['অর্ডারের দাম, অগ্রিম ও বাকি দেখা', 'View price, advance and dues of orders'], false],
                'commerce.furniture.money.take' => [['অর্ডারের অগ্রিম ও টাকা নেওয়া', 'Take advances and money of orders'], false],
                'commerce.furniture.money.manage' => [['বিল, ছাড়, টাকা ফেরত ও অর্ডার বাতিল', 'Bills, discounts, money given back, calling off orders'], false],
                'commerce.furniture.make.view' => [['কাঠ চেরাই, কাটা ও বানানো দেখা', 'View sawing, cutting and making'], false],
                'commerce.furniture.make.record' => [['কাঠ ও মাল কত লাগল, কী তৈরি হলো লেখা', 'Record wood and goods used, and what was made'], false],
                'commerce.furniture.make.manage' => [['চেরাই ও বানানোর ভুল লেখা বাতিল করা', 'Take back wrong entries of sawing and making'], false],
                'commerce.furniture.cost.view' => [['অর্ডার ধরে খরচ ও লাভ দেখা', 'View cost and profit of each order'], false],
                'commerce.furniture.wage.view' => [['কারিগরের মজুরি ও পাওনা দেখা', 'View wages of the makers and what is owed'], false],
                'commerce.furniture.wage.manage' => [['মজুরির হার ঠিক করা, মজুরি হিসাব ও দেওয়া', 'Set rates, reckon and pay wages'], false],
                'commerce.furniture.plan.view' => [['কিস্তির বিক্রি ও বাকি দেখা', 'View sales by instalments and dues'], false],
                'commerce.furniture.plan.manage' => [['কিস্তিতে বিক্রি ও কিস্তি নেওয়া', 'Sell by instalments and take instalments'], false],
            ]],
            // Batch 42: a brick kiln (M72). Money given ahead to sardars and workers is a loan and private.
            'commerce.brick' => [['ইটভাটা', 'Brick kiln'], 'M72', [
                'commerce.brick.season.view' => [['ভাটার মৌসুম, কাঁচা ও পোড়া ইটের হিসাব দেখা', 'View seasons, raw and burnt bricks'], false],
                'commerce.brick.season.record' => [['কত ইট তৈরি, বোঝাই ও নামানো হলো লেখা', 'Record bricks made, loaded and taken out'], false],
                'commerce.brick.season.manage' => [['মৌসুম খোলা ও বন্ধ করা, ভুল লেখা বাতিল', 'Open and close seasons, take back wrong entries'], false],
                'commerce.brick.cost.view' => [['কয়লা, মাটি ও পরিবহনের খরচ, হাজারে খরচ দেখা', 'View cost of coal, soil and transport, and cost per thousand'], false],
                'commerce.brick.cost.record' => [['ভাটার খরচ ও কয়লা ব্যবহার লেখা', 'Record costs of the kiln and coal used'], false],
                'commerce.brick.wage.view' => [['ভাটার মজুরি ও পাওনা দেখা', 'View wages of the kiln and what is owed'], false],
                'commerce.brick.wage.manage' => [['মজুরির হার ঠিক করা, মজুরি হিসাব ও দেওয়া', 'Set rates, reckon and pay wages'], false],
                'commerce.brick.dadon.view' => [['সর্দার ও শ্রমিকের দাদন দেখা', 'View money given ahead to sardars and workers'], false],
                'commerce.brick.dadon.manage' => [['দাদন দেওয়া ও মৌসুম শেষে মেলানো', 'Give money ahead and settle it at the end of the season'], false],
                // Batch 43 (M72.04): bricks by class; selling keeps the common keys of sales, cost prices the key commerce.brick.cost.view.
                'commerce.brick.stock.view' => [['শ্রেণি ধরে ইটের স্টক দেখা', 'View bricks in stock by class'], false],
                'commerce.brick.stock.record' => [['ইটের শ্রেণি ভাগ করে স্টকে তোলা', 'Sort bricks by class into the stock'], false],
                'commerce.brick.stock.manage' => [['শ্রেণি ও দাম ঠিক করা, ভুল লেখা বাতিল', 'Set classes and prices, take back wrong entries'], false],
            ]],
            // Batch 43: a school or madrasa (M73). Most students are children: who they are, what they owe and what a teacher earns is private.
            'education.school' => [['স্কুল ও মাদ্রাসা', 'School and madrasa'], 'M73', [
                'education.school.student.view' => [['ছাত্র, ক্লাস ও অভিভাবক দেখা', 'View students, classes and guardians'], false],
                'education.school.student.manage' => [['ক্লাস, ভর্তি, শাখা বদল, অভিভাবকের সম্মতি ও চলে যাওয়া লেখা', 'Write classes, admission, changes, consent of guardians and leaving'], false],
                'education.school.fee.view' => [['ছাত্রের ফি, ছাড় ও বাকি দেখা', 'View fees, discounts and dues of students'], false],
                'education.school.fee.take' => [['ফি নেওয়া ও রসিদ দেওয়া', 'Take fees and give receipts'], false],
                'education.school.fee.manage' => [['ফি ঠিক করা, মাসের ফি বসানো, ছাড়, মাফ ও রসিদ বাতিল', 'Set fees, open a month, discounts, letting off and taking back receipts'], false],
                'education.school.message.send' => [['অভিভাবককে বাকি ও রসিদের SMS পাঠানো', 'Send SMS on dues and receipts to guardians'], false],
                'education.school.pay.view' => [['শিক্ষক ও কর্মচারীর বেতন দেখা', 'View pay of teachers and staff'], false],
                'education.school.pay.manage' => [['শিক্ষক ও কর্মচারীর বেতন লেখা ও দেওয়া', 'Write and give pay of teachers and staff'], false],
                'education.school.gift.view' => [['দান ও দাতাদের দেখা', 'View donations and donors'], false],
                'education.school.gift.record' => [['দান নেওয়া ও রসিদ দেওয়া', 'Take donations and give receipts'], false],
                'education.school.gift.manage' => [['দানের ভুল লেখা বাতিল করা', 'Take back wrong entries of donations'], false],
                'education.school.cost.view' => [['প্রতিষ্ঠানের খরচ দেখা', 'View costs of the institution'], false],
                'education.school.cost.record' => [['প্রতিষ্ঠানের খরচ লেখা', 'Record costs of the institution'], false],
                'education.school.fund.view' => [['আলাদা তহবিল দেখা', 'View separate funds'], false],
                'education.school.fund.manage' => [['তহবিল খোলা, বদলানো ও এক তহবিল থেকে আরেকটায় নেওয়া', 'Open and change funds, move money between them'], false],
                'education.school.report.view' => [['ক্লাস ধরে আয় ও বাকির রিপোর্ট দেখা', 'View reports of income and dues by class'], false],
            ]],
            // Batch 43: a coaching centre (M74).
            'education.coaching' => [['কোচিং সেন্টার', 'Coaching centre'], 'M74', [
                'education.coaching.batch.view' => [['ব্যাচ ও ক্লাসের সময় দেখা', 'View batches and the timetable'], false],
                'education.coaching.batch.manage' => [['ব্যাচ, শিক্ষকের নাম ও ক্লাসের সময় লেখা', 'Write batches, names of teachers and the timetable'], false],
                'education.coaching.student.view' => [['ছাত্র ও অভিভাবক দেখা', 'View students and guardians'], false],
                'education.coaching.student.manage' => [['ভর্তি, ব্যাচ বদল, অভিভাবকের সম্মতি ও চলে যাওয়া লেখা', 'Write admission, changes of batch, consent of guardians and leaving'], false],
                'education.coaching.fee.view' => [['ছাত্রের ফি, ছাড় ও বাকি দেখা', 'View fees, discounts and dues of students'], false],
                'education.coaching.fee.take' => [['ফি নেওয়া ও রসিদ দেওয়া', 'Take fees and give receipts'], false],
                'education.coaching.fee.manage' => [['ফি ঠিক করা, মাসের ফি বসানো, ছাড়, মাফ ও রসিদ বাতিল', 'Set fees, open a month, discounts, letting off and taking back receipts'], false],
                'education.coaching.message.send' => [['অভিভাবককে বাকি ও রসিদের SMS পাঠানো', 'Send SMS on dues and receipts to guardians'], false],
                'education.coaching.report.view' => [['ব্যাচ ধরে আয় ও বাকির রিপোর্ট দেখা', 'View reports of income and dues by batch'], false],
                // Batch 44 (M74.03 to M74.05): attendance, pay of teachers, costs and profit.
                'education.coaching.presence.view' => [['ছাত্রের হাজিরা দেখা', 'View attendance of students'], false],
                'education.coaching.presence.record' => [['ছাত্রের হাজিরা নেওয়া', 'Take attendance of students'], false],
                'education.coaching.pay.view' => [['শিক্ষকের সম্মানী দেখা', 'View pay of teachers'], false],
                'education.coaching.pay.manage' => [['শিক্ষকের সম্মানীর হার, হিসাব ও দেওয়া', 'Set rates of teachers, reckon and give their pay'], false],
                'education.coaching.cost.view' => [['কোচিংয়ের খরচ দেখা', 'View costs of the centre'], false],
                'education.coaching.cost.record' => [['ভাড়া ও অন্য খরচ লেখা', 'Record rent and other costs'], false],
                'education.coaching.profit.view' => [['ব্যাচ ধরে লাভ দেখা', 'View profit by batch'], false],
            ]],
            // Batch 44: a private tutor (M75). His students are mostly children: who they are and what they owe is private.
            'education.tutor' => [['প্রাইভেট টিউটর', 'Private tutor'], 'M75', [
                'education.tutor.student.view' => [['ছাত্র, অভিভাবক ও পড়ানোর সময় দেখা', 'View students, guardians and the times of lessons'], false],
                'education.tutor.student.manage' => [['ছাত্র, অভিভাবকের সম্মতি ও পড়ানোর সময় লেখা', 'Write students, consent of guardians and the times of lessons'], false],
                'education.tutor.lesson.view' => [['পড়ানোর দিনের খাতা দেখা', 'View the book of days taught'], false],
                'education.tutor.lesson.record' => [['কোন দিন পড়ানো হলো লেখা', 'Write the days taught'], false],
                'education.tutor.fee.view' => [['বেতন ও বাকি দেখা', 'View fees and dues'], false],
                'education.tutor.fee.take' => [['বেতন নেওয়া ও রসিদ দেওয়া', 'Take fees and give receipts'], false],
                'education.tutor.fee.manage' => [['বেতন ঠিক করা, মাস বসানো, মাফ ও রসিদ বাতিল', 'Set fees, open a month, let off and take back receipts'], false],
                'education.tutor.message.send' => [['অভিভাবককে বেতনের SMS পাঠানো', 'Send SMS on fees to guardians'], false],
                'education.tutor.report.view' => [['আয় ও বাকির রিপোর্ট দেখা', 'View reports of income and dues'], false],
            ]],
            // Batch 44: a doctor's chamber (M76). That somebody comes to a doctor is health data: names have a key of their own.
            'health.chamber' => [['ডাক্তারের চেম্বার', 'Doctor\'s chamber'], 'M76', [
                'health.chamber.serial.view' => [['দিনের সিরিয়াল দেখা', 'View serials of the day'], false],
                'health.chamber.serial.record' => [['সিরিয়াল দেওয়া, ডাকা ও বদলানো', 'Give, call and change serials'], false],
                'health.chamber.hours.manage' => [['চেম্বারের দিন, সময় ও SMS-এর নিয়ম ঠিক করা', 'Set days and hours of the chamber and rules of SMS'], false],
                'health.chamber.patient.view' => [['রোগীর নাম ও মোবাইল দেখা', 'View names and mobile numbers of patients'], false],
                'health.chamber.patient.manage' => [['রোগীর নাম, মোবাইল ও সম্মতি লেখা, মুছে দেওয়া', 'Write and take off names, mobile numbers and consent of patients'], false],
                'health.chamber.message.send' => [['রোগীকে সিরিয়ালের SMS পাঠানো', 'Send SMS on serials to patients'], false],
                'health.chamber.fee.view' => [['ভিজিটের ফি ও রসিদ দেখা', 'View visit fees and receipts'], false],
                'health.chamber.fee.take' => [['ভিজিটের ফি নেওয়া ও রসিদ দেওয়া', 'Take visit fees and give receipts'], false],
                'health.chamber.fee.manage' => [['ফি ঠিক করা, ছাড় ও রসিদ বাতিল', 'Set fees, discounts and take back receipts'], false],
                'health.chamber.income.view' => [['চেম্বারের আয় ও খরচ দেখা', 'View income and costs of the chamber'], false],
                'health.chamber.pay.view' => [['সহকারীর বেতন দেখা', 'View pay of assistants'], false],
                'health.chamber.pay.manage' => [['সহকারীর বেতন লেখা ও দেওয়া', 'Write and give pay of assistants'], false],
                'health.chamber.place.manage' => [['একাধিক চেম্বার যোগ করা ও ঠিক করা', 'Add and set several chambers'], false], // batch 45 (M76.04)
            ]],
            // Batch 45: a diagnostic centre (M77). Which test somebody had can itself tell of an illness: names have a key of their own, and so has the money of a referring doctor.
            'health.diagnostic' => [['ডায়াগনস্টিক সেন্টার', 'Diagnostic centre'], 'M77', [
                'health.diagnostic.test.view' => [['টেস্টের তালিকা ও দাম দেখা', 'View the list of tests and prices'], false],
                'health.diagnostic.test.manage' => [['টেস্ট ও দাম ঠিক করা', 'Set tests and prices'], false],
                'health.diagnostic.bill.view' => [['রোগীর বিল ও কোন টেস্ট দেখা', 'View bills of patients and their tests'], false],
                'health.diagnostic.bill.record' => [['রোগীর বিল লেখা ও টাকা নেওয়া', 'Write bills of patients and take money'], false],
                'health.diagnostic.bill.manage' => [['বেশি ছাড়, টেস্ট বাদ, টাকা ফেরত ও বিল বাতিল', 'Larger discounts, leaving out tests, giving money back and taking back bills'], false],
                'health.diagnostic.patient.view' => [['রোগীর নাম ও মোবাইল দেখা', 'View names and mobile numbers of patients'], false],
                'health.diagnostic.patient.manage' => [['রোগীর নাম, মোবাইল ও সম্মতি লেখা, মুছে দেওয়া', 'Write and take off names, mobile numbers and consent of patients'], false],
                'health.diagnostic.ready.record' => [['কাগজ প্রস্তুত ও দেওয়া হয়েছে লেখা', 'Write that papers are ready and handed over'], false],
                'health.diagnostic.message.send' => [['কাগজ প্রস্তুতের SMS পাঠানো', 'Send SMS that papers are ready'], false],
                'health.diagnostic.referrer.view' => [['রেফার করা ডাক্তারের হিসাব দেখা', 'View accounts of referring doctors'], false],
                'health.diagnostic.referrer.manage' => [['রেফার করা ডাক্তার, হার ও টাকা দেওয়া', 'Set referring doctors, rates and give money'], false],
                'health.diagnostic.reagent.view' => [['রিএজেন্ট ও কিটের স্টক ও মেয়াদ দেখা', 'View stock and expiry of reagents and kits'], false],
                'health.diagnostic.reagent.record' => [['রিএজেন্ট ও কিট ব্যবহার লেখা', 'Record use of reagents and kits'], false],
                'health.diagnostic.income.view' => [['সেন্টারের আয় ও খরচ দেখা', 'View income and costs of the centre'], false],
            ]],
            // Batch 45: a vet clinic (M78). Goods, purchases, the counter, sales and collections keep the common keys.
            'health.vet' => [['পশু চিকিৎসা ক্লিনিক', 'Vet clinic'], 'M78', [
                'health.vet.animal.view' => [['পশু ও মালিকের তথ্য দেখা', 'View animals and their owners'], false],
                'health.vet.animal.manage' => [['পশু ও মালিকের তথ্য লেখা', 'Write animals and their owners'], false],
                'health.vet.visit.view' => [['চিকিৎসার ভিজিট দেখা', 'View treatment visits'], false],
                'health.vet.visit.record' => [['চিকিৎসার ভিজিট লেখা ও বিল করা', 'Record treatment visits and bill them'], false],
                'health.vet.fee.manage' => [['ফি ও খামারে যাওয়ার চার্জ ঠিক করা, ভিজিট বাতিল', 'Set fees and charges of farm visits, take back visits'], false],
                'health.vet.vaccine.view' => [['টিকার তালিকা ও পরের দিন দেখা', 'View vaccines and their next days'], false],
                'health.vet.vaccine.record' => [['টিকা দেওয়া ও পরের দিন লেখা', 'Record vaccines and their next days'], false],
                'health.vet.message.send' => [['মালিককে টিকার SMS পাঠানো ও নিয়ম ঠিক করা', 'Send SMS on vaccines to owners and set their rules'], false],
                'health.vet.report.view' => [['ক্লিনিকের আয় ও খরচ দেখা', 'View income and costs of the clinic'], false],
            ]],
            // Batch 46: a restaurant or food hotel (M82). Goods, sales and collections keep the common keys. A recipe is a secret of the house.
            'service.restaurant' => [['রেস্টুরেন্ট ও খাবারের হোটেল', 'Restaurant and food hotel'], 'M82', [
                'service.restaurant.menu.view' => [['মেনু ও দাম দেখা', 'View the menu and prices'], false],
                'service.restaurant.menu.manage' => [['মেনু, দাম, টেবিল ও ওয়েটার ঠিক করা', 'Set the menu, prices, tables and waiters'], false],
                'service.restaurant.recipe.view' => [['রেসিপি ও প্রতি প্লেটের খরচ দেখা', 'View recipes and the cost of a plate'], false],
                'service.restaurant.recipe.manage' => [['রেসিপি লেখা ও বদলানো', 'Write and change recipes'], false],
                'service.restaurant.order.view' => [['টেবিল ও অর্ডার দেখা', 'View tables and orders'], false],
                'service.restaurant.order.record' => [['অর্ডার নেওয়া ও বদলানো', 'Take and change orders'], false],
                'service.restaurant.order.cancel' => [['রান্নাঘরে যাওয়া খাবার ও অর্ডার বাতিল', 'Call off food that went to the kitchen, and orders'], false],
                'service.restaurant.kitchen.record' => [['রান্নাঘরের স্লিপ দেখা ও তৈরি লেখা', 'View kitchen slips and write that food is ready'], false],
                'service.restaurant.bill.record' => [['বিল করা, ভাগ করা ও টাকা নেওয়া', 'Make and split bills and take money'], false],
                'service.restaurant.bill.manage' => [['VAT ও সার্ভিস চার্জ ঠিক করা, বিল বাতিল', 'Set VAT and the service charge, take back bills'], false],
                'service.restaurant.market.view' => [['বাজার ও নষ্ট খাবার দেখা', 'View market buying and wasted food'], false],
                'service.restaurant.market.record' => [['বাজার ও নষ্ট খাবার লেখা', 'Record market buying and wasted food'], false],
                'service.restaurant.report.view' => [['দিন শেষের হিসাব, ওয়েটারের বিক্রি ও লাভ দেখা', 'View the close of the day, sales by waiter and profit'], false],
            ]],
            // Batch 46: a pharmacy (M83). Medicines, purchases, the counter, lots and licences keep the common keys. No prescriptions and no register of controlled medicine (the owner, 13 Dec 2026).
            'commerce.pharmacy' => [['ফার্মেসি', 'Pharmacy'], 'M83', [
                'commerce.pharmacy.company.view' => [['কোম্পানির পাওনা দেখা', 'View dues to companies'], false],
                'commerce.pharmacy.company.manage' => [['কোম্পানি, টার্গেট ও কমিশন ঠিক করা', 'Set companies, targets and commission'], false],
                'commerce.pharmacy.return.view' => [['কোম্পানিকে ফেরত ও বদল দেখা', 'View returns to and exchanges with companies'], false],
                'commerce.pharmacy.return.record' => [['কোম্পানিকে ফেরত ও বদল লেখা', 'Record returns to and exchanges with companies'], false],
                'commerce.pharmacy.report.view' => [['ফার্মেসির বিক্রি ও লাভ দেখা', 'View sales and profit of the pharmacy'], false],
            ]],
            // Batch 47: a garage or workshop (M84). Goods, sales, collections and purchases keep the common keys.
            'service.garage' => [['গ্যারেজ ও ওয়ার্কশপ', 'Garage and workshop'], 'M84', [
                'service.garage.vehicle.view' => [['গ্রাহকের গাড়ি ও আগের কাজ দেখা', 'View vehicles of customers and their past work'], false],
                'service.garage.vehicle.manage' => [['গ্রাহকের গাড়ি যোগ ও বদল', 'Add and change vehicles of customers'], false],
                'service.garage.job.view' => [['জব কার্ড দেখা', 'View job cards'], false],
                'service.garage.job.record' => [['জব কার্ড খোলা, আনুমানিক খরচ, সম্মতি ও কাজ লেখা', 'Open job cards, write estimates, consent and work'], false],
                'service.garage.job.manage' => [['জব কার্ড বাতিল ও গ্যারেজের নিয়ম ঠিক করা', 'Cancel job cards and set the rules of the garage'], false],
                'service.garage.work.record' => [['নিজের কাজের তালিকা দেখা ও কাজ শেষ লেখা', 'View the list of work and write that it is done'], false],
                'service.garage.bill.record' => [['বিল করা, টাকা নেওয়া ও গাড়ি ফেরত', 'Make bills, take money and hand vehicles back'], false],
                'service.garage.bill.manage' => [['বিল বাতিল', 'Take back bills'], false],
                'service.garage.wage.view' => [['মেকানিকের কমিশন ও মজুরি দেখা', 'View commission and wages of mechanics'], false],
                'service.garage.wage.manage' => [['মেকানিক, কমিশনের নিয়ম ও মজুরি ঠিক করা', 'Set mechanics, rules of commission and wages'], false],
                'service.garage.reminder.view' => [['ওয়ারেন্টি ও পরের সার্ভিস দেখা', 'View warranties and next services'], false],
                'service.garage.reminder.manage' => [['ওয়ারেন্টি, পরের সার্ভিস ও SMS ঠিক করা', 'Set warranties, next services and SMS'], false],
                'service.garage.report.view' => [['গ্যারেজের আয় ও লাভ দেখা', 'View income and profit of the garage'], false],
            ]],
            // Batch 40: a bakery or sweet shop (M67); goods, purchases, the counter, sales and collections keep the common keys. A recipe is a secret of the shop; what a maker earns is private.
            'commerce.bakery' => [['বেকারি ও মিষ্টির দোকান', 'Bakery and sweets'], 'M67', [
                'commerce.bakery.recipe.view' => [['রেসিপি দেখা', 'View recipes'], false],
                'commerce.bakery.recipe.manage' => [['রেসিপি লেখা ও বদলানো', 'Write and change recipes'], false],
                'commerce.bakery.batch.view' => [['কত বানানো, বিক্রি ও নষ্ট হলো দেখা', 'View what was made, sold and wasted'], false],
                'commerce.bakery.batch.record' => [['উৎপাদন ও দিন শেষের নষ্ট লেখা', 'Record production and waste of the day'], false],
                'commerce.bakery.batch.manage' => [['উৎপাদনের ভুল লেখা বাতিল করা', 'Take back a wrong entry of production'], false],
                'commerce.bakery.order.view' => [['অনুষ্ঠানের অর্ডার দেখা', 'View orders for events'], false],
                'commerce.bakery.order.manage' => [['অনুষ্ঠানের অর্ডার নেওয়া, বদলানো ও দেওয়া', 'Take, change and hand over orders for events'], false],
                'commerce.bakery.supply.view' => [['দোকান ও আউটলেটে মাল দেওয়া ও বাকি দেখা', 'View goods given to shops and outlets, and dues'], false],
                'commerce.bakery.supply.record' => [['দোকান ও আউটলেটে মাল দেওয়া ও ফেরত লেখা', 'Record goods given to shops and outlets, and returns'], false],
                'commerce.bakery.supply.manage' => [['আউটলেট ও দাম ঠিক করা, লেখা বাতিল করা', 'Set outlets and prices, take back entries'], false],
                'commerce.bakery.wage.view' => [['কারিগরের মজুরি ও পাওনা দেখা', 'View wages of makers and what they are owed'], false],
                'commerce.bakery.wage.manage' => [['মজুরির হার ঠিক করা, মজুরি হিসাব ও দেওয়া', 'Set rates, reckon and pay wages of makers'], false],
            ]],
            // Batch 40: catering, decorator and community centre (M68). Who only looks at the calendar sees no money.
            'service.events' => [['ক্যাটারিং, ডেকোরেটর ও কমিউনিটি সেন্টার', 'Catering, decorator and community centre'], 'M68', [
                'service.events.booking.view' => [['অনুষ্ঠানের ক্যালেন্ডার ও বুকিং দেখা', 'View the calendar and bookings of events'], false],
                'service.events.booking.manage' => [['বুকিং নেওয়া ও বদলানো', 'Take and change bookings'], false],
                'service.events.money.view' => [['বুকিংয়ের দাম, অগ্রিম ও বাকি দেখা', 'View price, advance and dues of a booking'], false],
                'service.events.money.take' => [['বুকিংয়ের টাকা নেওয়া', 'Take money for a booking'], false],
                'service.events.money.manage' => [['বিল করা, বুকিং বাতিল, টাকা ফেরত ও বাতিলের নিয়ম', 'Make the bill, call off a booking, give money back, set the rules'], false],
                'service.events.package.view' => [['মেনু ও সাজসজ্জার প্যাকেজ দেখা', 'View menu and decoration packages'], false],
                'service.events.package.manage' => [['প্যাকেজ, দাম ও হল ঠিক করা', 'Set packages, prices and halls'], false],
                'service.events.cost.view' => [['অনুষ্ঠানের খরচ দেখা', 'View costs of an event'], false],
                'service.events.cost.record' => [['অনুষ্ঠানের বাজার, বাবুর্চি, শ্রমিক ও ভাড়ার খরচ লেখা', 'Record bazar, cooks, labour and hire of an event'], false],
                // Batch 41 (M68.05, M68.06): own things of a decorator, lending them for rent, and what an event leaves over.
                'service.events.gear.view' => [['ডেকোরেটরের জিনিস ও কবে কত খালি দেখা', 'View things of the decorator and how many are free'], false],
                'service.events.gear.manage' => [['ডেকোরেটরের জিনিস, সংখ্যা ও ভাড়া ঠিক করা', 'Set things of the decorator, their number and rent'], false],
                'service.events.hire.view' => [['জিনিস ভাড়ায় দেওয়ার হিসাব ও বাকি দেখা', 'View things lent for rent, and dues'], false],
                'service.events.hire.record' => [['জিনিস ভাড়ায় দেওয়া, ফেরত ও টাকা নেওয়া লেখা', 'Record things lent, returned, and money taken'], false],
                'service.events.hire.manage' => [['ভাড়ার বিল, জামানত ফেরত, ছাড় ও বাতিল', 'Bills, deposits given back, discounts and taking back of things lent'], false],
                'service.events.profit.view' => [['অনুষ্ঠান ধরে লাভ-ক্ষতি দেখা', 'View profit and loss of each event'], false],
            ]],
            // Batch 41: hotel, guest house and resort (M69). The number and picture of an identity paper have a key of their own.
            'service.hotel' => [['হোটেল, গেস্ট হাউস ও রিসোর্ট', 'Hotel, guest house and resort'], 'M69', [
                'service.hotel.room.view' => [['রুম, দাম ও কোন রুম খালি দেখা', 'View rooms, prices and which are free'], false],
                'service.hotel.room.clean' => [['রুম পরিষ্কার বা বন্ধ চিহ্ন দেওয়া', 'Mark a room clean or out of use'], false],
                'service.hotel.room.manage' => [['রুম, ধরন ও দিনের দাম ঠিক করা', 'Set rooms, kinds and prices by day'], false],
                'service.hotel.booking.view' => [['রুমের বুকিং ও ক্যালেন্ডার দেখা', 'View bookings and the calendar of rooms'], false],
                'service.hotel.booking.manage' => [['বুকিং নেওয়া ও বদলানো', 'Take and change bookings'], false],
                'service.hotel.guest.view' => [['অতিথির খাতা দেখা', 'View the guest book'], false],
                'service.hotel.guest.manage' => [['চেক-ইন, চেক-আউট ও অতিথির খাতা লেখা', 'Check guests in and out, write the guest book'], false],
                'service.hotel.guest.paper' => [['অতিথির পরিচয়পত্রের নম্বর ও ছবি দেখা', 'See the number and picture of a guest\'s identity paper'], false],
                'service.hotel.bill.view' => [['অতিথির বিল, অগ্রিম ও বাকি দেখা', 'View bills, advances and dues of guests'], false],
                'service.hotel.bill.record' => [['রুমের বিলে খাবার ও সেবা যোগ করা, টাকা নেওয়া', 'Add food and services to the bill of a room, take money'], false],
                'service.hotel.bill.manage' => [['দাম কমানো, বিল ফেরানো, বুকিং বাতিল, টাকা ফেরত ও নিয়ম', 'Lower a price, take back a bill, call off a booking, give money back, set the rules'], false],
                'service.hotel.agent.view' => [['অনলাইন এজেন্টের কমিশন ও হিসাব দেখা', 'View commission and accounts of online agents'], false],
                'service.hotel.agent.manage' => [['অনলাইন এজেন্ট, কমিশন ও হিসাব মেলানো', 'Set online agents and commission, settle with them'], false],
                'service.hotel.report.view' => [['কত রুম ভরা ও রুমের আয়ের রিপোর্ট দেখা', 'View reports of occupancy and income of rooms'], false],
            ]],
            'commerce.seller' => [['অনলাইনে বিক্রি', 'Sell online'], 'M15', [
                'commerce.seller.profile.view' => [['বিক্রেতা যাচাইয়ের অবস্থা দেখা', 'View seller verification'], false],
                'commerce.seller.profile.update' => [['বিক্রেতার তথ্য ও এনআইডি দেওয়া', 'Give seller details and NID'], true],
                'commerce.seller.profile.submit' => [['যাচাইয়ের জন্য পাঠানো', 'Send for verification'], true],
                'commerce.seller.licence.view' => [['লাইসেন্স দেখা', 'View licences'], false],
                'commerce.seller.licence.create' => [['লাইসেন্স যোগ ও নবায়ন', 'Add and renew licences'], false],
                'commerce.seller.licence.update' => [['লাইসেন্স বদল', 'Edit licences'], false],
                'commerce.seller.licence.delete' => [['লাইসেন্স মুছে ফেলা', 'Delete licences'], true],
                'commerce.seller.store.view' => [['দোকানের পাতার সেটিংস দেখা', 'View store page settings'], false],
                'commerce.seller.store.update' => [['দোকানের পাতা বদল ও চালু করা', 'Edit and publish the store page'], false],
                // Batch 12: online products (M15.04, .05, .09 to .13), delivery rules (M15.06) and orders (M15.08).
                'commerce.seller.listing.view' => [['অনলাইনের পণ্য দেখা', 'View online products'], false],
                'commerce.seller.listing.create' => [['পণ্য অনলাইনে দেওয়া', 'Put products online'], false],
                'commerce.seller.listing.update' => [['অনলাইনের পণ্য, দাম ও অবস্থা বদল', 'Edit online products, prices and state'], false],
                'commerce.seller.listing.delete' => [['অনলাইনের পণ্যের খসড়া মুছে ফেলা', 'Delete drafts of online products'], false],
                'commerce.seller.delivery.view' => [['Delivery ও pickup-এর নিয়ম দেখা', 'View delivery and pickup rules'], false],
                'commerce.seller.delivery.update' => [['Delivery ও pickup-এর নিয়ম বদল', 'Change delivery and pickup rules'], false],
                'commerce.seller.order.view' => [['অনলাইন অর্ডার দেখা', 'View online orders'], false],
                'commerce.seller.order.update' => [['অর্ডার নেওয়া, প্যাক করা ও হাতে দেওয়া', 'Accept, pack and hand over orders'], false],
                'commerce.seller.order.cancel' => [['অর্ডার ফিরিয়ে দেওয়া ও বাতিল', 'Refuse and cancel orders'], false],
                // Batch 14: what the seller owes HisabDali (M18.05, .09, .12).
                'commerce.seller.dues.view' => [['HisabDali-র পাওনা ও ইনভয়েস দেখা', 'View what is due to HisabDali and invoices'], false],
                'commerce.seller.dues.pay' => [['HisabDali-কে টাকা দেওয়ার তথ্য পাঠানো', 'Send payment details to HisabDali'], false],
                // Batch 16: money couriers and delivery people hand over (M18.07).
                // Batch 16 (M18.11): where the seller's online money goes; the owner's, unless they give it to a role.
                'commerce.seller.payout.update' => [['অনলাইন টাকা কোন অ্যাকাউন্টে আসবে তা বদল', 'Change the account online money goes to'], true],
                'commerce.seller.remit.view' => [['কুরিয়ারের টাকার হিসাব দেখা', 'View money from couriers'], false],
                'commerce.seller.remit.create' => [['কুরিয়ারের টাকা মেলানোর খসড়া করা', 'Draft what couriers hand over'], false],
                'commerce.seller.remit.confirm' => [['কুরিয়ারের টাকা খাতায় লেখা ও তুলে নেওয়া', 'Write money from couriers in the books, or take it back'], false],
                // Batch 17: messages of buyers (M20.04), bargaining and bulk quotes (M16.05).
                'commerce.seller.chat.view' => [['ক্রেতার মেসেজ দেখা', 'View messages of buyers'], false],
                'commerce.seller.chat.reply' => [['ক্রেতার মেসেজের উত্তর দেওয়া', 'Answer messages of buyers'], false],
                'commerce.seller.offer.view' => [['দরদাম ও পাইকারি দাম চাওয়া দেখা', 'View price offers and bulk requests'], false],
                'commerce.seller.offer.update' => [['দরদামের উত্তর দেওয়া, দাম মানা', 'Answer price offers and agree on prices'], false],
                // Batch 18: products in front (M21.03); asking for one costs money.
                // Batch 18: offers and coupons (M21.01, M21.02); how much off is still limited by the role (M12.05).
                'commerce.seller.promotion.view' => [['অফার ও কুপন দেখা', 'View offers and coupons'], false],
                'commerce.seller.promotion.manage' => [['অফার ও কুপন খোলা, বদল ও বন্ধ করা', 'Open, change and stop offers and coupons'], false],
                'commerce.seller.featured.view' => [['সামনে রাখা পণ্য ও কতজন দেখল দেখা', 'View products in front and their figures'], false],
                'commerce.seller.featured.create' => [['টাকা দিয়ে পণ্য সামনে রাখা', 'Pay to put products in front'], false],
            ]],
            // Batch 22: selling services by booking (M81).
            'commerce.service' => [['সেবা বুকিং', 'Service booking'], 'M81', [
                'commerce.service.profile.view' => [['নিজের সেবা, দাম, এলাকা ও সময় দেখা', 'View own services, prices, areas and times'], false],
                'commerce.service.profile.manage' => [['নিজের সেবা, দাম, এলাকা ও সময় বদল', 'Change own services, prices, areas and times'], false],
                'commerce.service.booking.view' => [['সেবার বুকিং দেখা', 'View service bookings'], false],
                'commerce.service.booking.answer' => [['সেবার বুকিং নিশ্চিত বা না করা', 'Confirm or decline service bookings'], false],
                // Batch 23: the work itself (M81.06, M81.07), money of a bill (M81.09), a late cancel charge let off (M81.08), income and dues (M81.11).
                'commerce.service.job.work' => [['রওনা, কাজ শুরু, কাজের দাম পাঠানো ও শেষ করা', 'Set off, begin, send a quote and finish a job'], false],
                'commerce.service.bill.take' => [['সেবার বিলের টাকা নেওয়া লেখা', 'Write down money taken for a service bill'], false],
                'commerce.service.bill.let_off' => [['সেবার বিলে বা বাতিলের খরচে ছাড়', 'Let off a service bill or a cancel charge'], false],
                'commerce.service.money.view' => [['সেবার আয়, বাকি ও HisabDali-র পাওনা দেখা', 'View income of services, dues and what HisabDali is owed'], false],
                // Batch 48 (M81.16): yearly maintenance contracts and what members and offices get.
                'commerce.service.plan.view' => [['বার্ষিক চুক্তি, সদস্য ও অফিসের কাজ দেখা', 'View yearly contracts and work for members and offices'], false],
                'commerce.service.plan.manage' => [['বার্ষিক চুক্তির প্যাকেজ, দাম ও ছাড় ঠিক করা', 'Set packages, prices and discounts of yearly contracts'], false],
            ]],
            // Batch 22: packages of ads for shops and dealers (M80.12).
            'commerce.ads' => [['বিজ্ঞাপনের প্যাকেজ', 'Packages of ads'], 'M80', [
                'commerce.ads.package.view' => [['বিজ্ঞাপনের প্যাকেজ ও হিসাব দেখা', 'View packages of ads and their figures'], false],
                'commerce.ads.package.buy' => [['বিজ্ঞাপনের প্যাকেজ কেনা', 'Buy packages of ads'], false],
            ]],
            'core.purchase' => [['কেনা', 'Purchases'], 'M11', [
                'core.purchase.purchase.view' => [['কেনা দেখা', 'View purchases'], false],
                'core.purchase.purchase.create' => [['কেনা লেখা', 'Record purchases'], false],
                'core.purchase.purchase.reverse' => [['কেনা বাতিল ও সংশোধন (উল্টো এন্ট্রি)', 'Reverse or correct a purchase'], false],
                'core.purchase.purchase.export' => [['কেনার তালিকা প্রিন্ট বা Excel', 'Print or export purchases'], false],
                'core.purchase.supplier_payment.create' => [['সাপ্লায়ারকে টাকা দেওয়া লেখা', 'Record supplier payments'], false],
                'core.purchase.supplier_payment.reverse' => [['সাপ্লায়ারকে দেওয়া টাকা বাতিল', 'Reverse a supplier payment'], false],
                'core.purchase.return.create' => [['কেনা ফেরত লেখা', 'Record purchase returns'], false],
                'core.purchase.return.reverse' => [['কেনা ফেরত বাতিল', 'Reverse a purchase return'], false],
                'core.purchase.purchase.confirm_ai' => [['AI-খসড়া থেকে কেনা নিশ্চিত', 'Confirm a purchase from an AI draft'], false],
                'core.purchase.supplier_payment.confirm_ai' => [['AI-খসড়া থেকে টাকা দেওয়া নিশ্চিত', 'Confirm a supplier payment from an AI draft'], false],
            ]],
            'core.inventory' => [['পণ্য ও স্টক', 'Items and stock'], 'M09', [
                'core.inventory.item.view' => [['পণ্য ও স্টক দেখা', 'View items and stock'], false],
                'core.inventory.item.create' => [['পণ্য যোগ', 'Add items'], false],
                'core.inventory.item.update' => [['পণ্য বদল', 'Edit items'], false],
                'core.inventory.stock.adjust' => [['স্টক ঠিক করা (কম-বেশি)', 'Adjust stock'], false],
                'core.inventory.stock.view' => [['মজুদ ও গুদাম দেখা', 'View stock and stores'], false],
                'core.inventory.stock.store' => [['গুদাম যোগ ও বদল', 'Add and edit stores'], false],
                'core.inventory.stock.opening' => [['শুরুর মজুদ লেখা', 'Enter opening stock'], false],
                'core.inventory.stock.reverse' => [['মজুদের এন্ট্রি ফেরত', 'Reverse stock entries'], false],
                'core.inventory.lot.view' => [['লট দেখা', 'View lots'], false],
                'core.inventory.lot.update' => [['লটের মেয়াদ ও নোট বদল', 'Edit lot expiry and note'], false],
                'core.inventory.lot.export' => [['লটের তালিকা নামানো', 'Export lots'], false],
                // Batch 11 (M09.05): online stock, goods kept for orders, goods on the way.
                'core.inventory.online.view' => [['অনলাইনের মজুদ, অর্ডারের জন্য রাখা ও পথের মাল দেখা', 'View online stock, goods kept for orders and on the way'], false],
                'core.inventory.online.update' => [['অনলাইনে কতটুকু বিক্রি হবে ঠিক করা', 'Set how much may be sold online'], false],
                'core.inventory.online.release' => [['অর্ডারের জন্য রাখা মাল হাতে ছেড়ে দেওয়া', 'Let go goods kept for an order'], false],
            ]],
            'core.ledger' => [['হিসাব, ক্যাশ ও ব্যাংক', 'Accounts, cash and bank'], 'M13', [
                'core.ledger.ledger.view' => [['ক্যাশ বই ও টাকার হিসাব দেখা', 'View the cash book and money accounts'], false],
                'core.ledger.payment_account.create' => [['ক্যাশ, ব্যাংক বা মোবাইল হিসাব খোলা', 'Open cash, bank or mobile accounts'], false],
                'core.ledger.payment_account.update' => [['টাকার হিসাব বদল, বন্ধ ও পুরো নম্বর দেখা', 'Edit or close money accounts and see full numbers'], true],
                'core.ledger.cashbook.create' => [['ক্যাশ গোনা লেখা', 'Record cash counts'], false],
                'core.ledger.cashbook.reverse' => [['ক্যাশ গোনা বাতিল', 'Reverse a cash count'], false],
                'core.ledger.cashbook.export' => [['ক্যাশ বই প্রিন্ট বা Excel', 'Print or export the cash book'], false],
                'core.ledger.expense.view' => [['খরচ দেখা', 'View expenses'], false],
                'core.ledger.expense.create' => [['খরচ লেখা', 'Record expenses'], false],
                'core.ledger.expense.reverse' => [['খরচ বাতিল', 'Reverse an expense'], false],
                'core.ledger.expense.export' => [['খরচের তালিকা প্রিন্ট বা Excel', 'Print or export expenses'], false],
                'core.ledger.income.view' => [['আয় দেখা', 'View income'], false],
                'core.ledger.income.create' => [['আয় লেখা', 'Record income'], false],
                'core.ledger.income.reverse' => [['আয় বাতিল', 'Reverse an income entry'], false],
                'core.ledger.income.export' => [['আয়ের তালিকা প্রিন্ট বা Excel', 'Print or export income'], false],
                'core.ledger.expense.confirm_ai' => [['AI-খসড়া থেকে খরচ নিশ্চিত', 'Confirm an expense from an AI draft'], false],
                'core.ledger.income.confirm_ai' => [['AI-খসড়া থেকে আয় নিশ্চিত', 'Confirm an income from an AI draft'], false],
                'core.ledger.account.view' => [['হিসাবের খাতা (চার্ট) দেখা', 'View the chart of accounts'], false],
                'core.ledger.account.create' => [['হিসাবের খাতা (চার্ট) বদল', 'Change the chart of accounts'], false],
                'core.ledger.voucher.reverse' => [['ভাউচার বাতিল (উল্টো এন্ট্রি)', 'Reverse a voucher'], false],
                'core.ledger.transfer.view' => [['এক হিসাব থেকে আরেক হিসাবে টাকা নেওয়া দেখা', 'View transfers between accounts'], false],
                'core.ledger.transfer.create' => [['এক হিসাব থেকে আরেক হিসাবে টাকা নেওয়া লেখা', 'Record transfers between accounts'], false],
                'core.ledger.opening.view' => [['শুরুর ব্যালেন্স ও বাকি দেখা', 'View opening balances'], false],
                'core.ledger.opening.create' => [['শুরুর ব্যালেন্স ও বাকি লেখা', 'Enter opening balances'], false],
                'core.ledger.loan.view' => [['ঋণ ও দাদন দেখা', 'View loans'], false],
                'core.ledger.loan.create' => [['ঋণ ও দাদন লেখা', 'Record loans'], false],
                'core.ledger.loan.update' => [['ঋণের শর্ত বদল', 'Change loan terms'], false],
                'core.ledger.loan.reverse' => [['ঋণের লেনদেন বাতিল', 'Reverse a loan entry'], false],
                'core.ledger.loan.export' => [['ঋণের তালিকা প্রিন্ট বা Excel', 'Print or export loans'], false],
                'core.ledger.bill.view' => [['নিয়মিত বিল দেখা', 'View recurring bills'], false],
                'core.ledger.bill.create' => [['নিয়মিত বিল যোগ করা', 'Add recurring bills'], false],
                'core.ledger.bill.update' => [['নিয়মিত বিল বদল বা বন্ধ', 'Edit or switch off recurring bills'], false],
                'core.ledger.bill.pay' => [['বিল পরিশোধ, বিল তোলা বা বাদ দেওয়া', 'Mark bills paid, post or skip them'], false],
                'core.ledger.petty.view' => [['খুচরা ক্যাশ দেখা', 'View petty cash'], false],
                'core.ledger.petty.create' => [['খুচরা ক্যাশ খোলা', 'Open a petty cash box'], false],
                'core.ledger.petty.update' => [['খুচরা ক্যাশ বদল', 'Edit a petty cash box'], false],
                'core.ledger.petty.top_up' => [['খুচরা ক্যাশ ভরা', 'Top up petty cash'], false],
                'core.ledger.staff.view' => [['স্টাফের হাতের টাকা দেখা', 'View cash with staff'], false],
                'core.ledger.staff.advance' => [['স্টাফকে অগ্রিম দেওয়া', 'Give staff advances'], false],
                'core.ledger.staff.settle' => [['স্টাফের অগ্রিমের হিসাব মেলানো', 'Settle staff advances'], false],
                'core.ledger.profit.view' => [['লাভ-ক্ষতি দেখা', 'View profit and loss'], false],
                'core.ledger.profit.export' => [['লাভ-ক্ষতি প্রিন্ট বা Excel', 'Print or export profit and loss'], false],
                'core.ledger.owner_money.view' => [['মালিকের টাকা আনা-নেওয়া দেখা', 'View owner money in and out'], true],
                'core.ledger.owner_money.create' => [['মালিকের টাকা আনা-নেওয়া', 'Owner money in and out'], true],
                'core.ledger.owner_money.reverse' => [['মালিকের টাকা আনা-নেওয়া বাতিল', 'Reverse owner money'], true],
                'core.ledger.inter_business.view' => [['নিজের দুই ব্যবসার মধ্যে টাকা দেখা', 'View money between own businesses'], true],
                'core.ledger.inter_business.reverse' => [['নিজের দুই ব্যবসার মধ্যে টাকা বাতিল', 'Reverse money between own businesses'], true],
                // Batch 21: buying in instalments (M13.10), closing the year (M13.20).
                'core.ledger.instalment.view' => [['কিস্তির তালিকা দেখা', 'View instalments'], false],
                'core.ledger.instalment.create' => [['কিস্তিতে কেনা লেখা', 'Record purchases in instalments'], false],
                'core.ledger.instalment.update' => [['কিস্তির দিন ও শর্ত বদল', 'Change instalment days and terms'], false],
                'core.ledger.instalment.pay' => [['কিস্তি পরিশোধ লেখা', 'Record instalments paid'], false],
                'core.ledger.instalment.reverse' => [['কিস্তির লেনদেন বাতিল', 'Reverse an instalment entry'], false],
                'core.ledger.year.view' => [['বছর শেষের হিসাব দেখা', 'View year-end closing'], false],
                // Batch 26 (M13.19): zakat; only to whom the owner gives it.
                'core.ledger.zakat.view' => [['যাকাতের হিসাব দেখা', 'View zakat'], false],
                'core.ledger.zakat.manage' => [['যাকাতের হিসাব করা ও বদল', 'Work out and change zakat'], false],
                'core.ledger.zakat.pay' => [['যাকাত দেওয়া লেখা ও বাতিল', 'Record zakat paid and take it back'], false],
                'core.ledger.year.close' => [['বছরের হিসাব বন্ধ করা', 'Close a year'], false],
                'core.ledger.year.reopen' => [['বন্ধ বছর আবার খোলা', 'Open a closed year again'], false],
                // Batch 9: M13.15 cheque register and post-dated cheques, M13.18 VAT.
                'core.ledger.cheque.view' => [['চেক রেজিস্টার ও পোস্ট-ডেটেড চেক দেখা', 'View the cheque register and post-dated cheques'], false],
                'core.ledger.cheque.create' => [['চেক লেখা (পাওয়া বা দেওয়া)', 'Record cheques (received or issued)'], false],
                'core.ledger.cheque.update' => [['চেক বদল, জমা দেওয়া, ফেরত বা বাতিল', 'Edit, deposit, return or cancel cheques'], false],
                'core.ledger.cheque.clear' => [['চেক ক্লিয়ার বা বাউন্স (ব্যাংকে টাকা ওঠে)', 'Clear or bounce cheques (posts to the bank)'], false],
                // Batch 15: M13.16 bank reconciliation. Writing charges and interest in the books, and finishing, have keys of their own.
                'core.ledger.bank_recon.view' => [['ব্যাংক মেলানো দেখা', 'View bank reconciliation'], false],
                'core.ledger.bank_recon.create' => [['স্টেটমেন্ট আনা ও খাতার সাথে মেলানো', 'Bring in statements and match them'], false],
                'core.ledger.bank_recon.post' => [['স্টেটমেন্ট থেকে চার্জ ও সুদ খাতায় লেখা', 'Write charges and interest from a statement'], false],
                'core.ledger.bank_recon.finish' => [['ব্যাংক মেলানো শেষ করা ও আবার খোলা', 'Finish and reopen a reconciliation'], false],
                'core.ledger.vat.view' => [['ভ্যাট হার, হিসাব পুস্তক ও মাসিক সারাংশ দেখা', 'View VAT rates, registers and the monthly summary'], false],
                'core.ledger.vat.create' => [['ভ্যাট হার যোগ করা', 'Add VAT rates'], false],
                'core.ledger.vat.update' => [['ভ্যাট হার, পণ্যের হার ও বিআইএন বদল', 'Change VAT rates, item rates and BINs'], false],
                'core.ledger.vat.delete' => [['ভ্যাট হার মোছা', 'Delete VAT rates'], false],
                'core.ledger.vat.export' => [['ভ্যাট হিসাব পুস্তক প্রিন্ট বা Excel', 'Print or export VAT registers and summary'], false],
            ]],
            // Batch 5 (MS3): business SMS, SMS purchases and imports.
            'core.notification' => [['SMS ও নোটিফিকেশন', 'SMS and notifications'], 'M22', [
                'core.notification.sms.view' => [['SMS-এর হিসাব ও ব্যালেন্স দেখা', 'View the SMS log and balance'], false],
                'core.notification.sms.update' => [['SMS-এর অবস্থা ঠিক করা ও ফেরত', 'Set SMS status and give SMS back'], true],
            ]],
            'core.billing' => [['SMS কেনা, ট্রায়াল ও ফি', 'Buying SMS, trial and fees'], 'M32', [
                'core.billing.subscription.view' => [['ট্রায়াল ও ফি দেখা', 'View trial and fee'], true],
                'core.billing.subscription.update' => [['প্ল্যান বাছাই ও ফি দেওয়া', 'Choose the plan and pay the fee'], true],
                'core.billing.sms.view' => [['SMS কেনা ও রসিদ দেখা', 'View SMS orders and receipts'], false],
                'core.billing.sms.create' => [['SMS কেনা, টাকার তথ্য দেওয়া, Sender ID আবেদন', 'Buy SMS, send payment details, apply for a sender ID'], true],
                // Batch 11: AI credit (M32.07).
                'core.billing.ai_credit.view' => [['AI ক্রেডিট, খাতা ও রসিদ দেখা', 'View AI credit, its book and receipts'], false],
                'core.billing.ai_credit.create' => [['AI ক্রেডিট কেনা ও টাকার তথ্য দেওয়া', 'Buy AI credit and send payment details'], true],
            ]],
            'core.security' => [['তথ্য আনা (ইমপোর্ট)', 'Importing data'], 'M26', [
                'core.security.import.create' => [['Excel বা CSV থেকে তথ্য আনা', 'Import from Excel or CSV'], true],
                'core.security.import.reverse' => [['আনা তথ্য ফেরত নেওয়া', 'Undo an import'], true],
                'core.security.business_data.export' => [['পুরো ব্যবসার তথ্যের কপি নেওয়া', 'Download a copy of the whole business'], true],
            ]],
            'core.report' => [['রিপোর্ট', 'Reports'], 'M23', [
                'core.report.dashboard.view' => [['ড্যাশবোর্ড দেখা', 'View the dashboard'], false],
                'core.report.money.view' => [['লাভ-ক্ষতি ও টাকার রিপোর্ট দেখা', 'View profit and money reports'], false],
                'core.report.report.export' => [['রিপোর্ট প্রিন্ট বা Excel', 'Print or export reports'], false],
                'core.report.sales.view' => [['বিক্রির রিপোর্ট দেখা', 'View the sales report'], false],
                'core.report.expense.view' => [['খরচের রিপোর্ট দেখা', 'View the expense report'], false],
                'core.report.stock.view' => [['মজুদের রিপোর্ট দেখা', 'View the stock report'], false],
                'core.report.area.view' => [['এলাকা অনুযায়ী বিক্রি ও বাকি দেখা', 'View sales and dues by area'], false],
                'core.report.area.export' => [['এলাকার রিপোর্ট প্রিন্ট ও Excel', 'Print and export the area report'], false],
                // Batch 23 (M23.07): what the business means to spend in a month.
                'core.report.budget.view' => [['মাসের বাজেট দেখা', 'View the monthly budget'], false],
                'core.report.budget.manage' => [['মাসের বাজেট ঠিক করা', 'Set the monthly budget'], false],
                // Batch 24 (M36.06): what looks unusual in the books: an expense, a short deposit, stock that does not match.
                'core.report.warning.view' => [['হিসাবের সতর্কতা দেখা', 'View warnings about the books'], false],
                'core.report.warning.manage' => [['সতর্কতা দেখা হয়েছে লেখা ও নিয়ম বদল', 'Settle warnings and change their rules'], false],
                'core.report.summary.view' => [['সব ব্যবসার সারাংশ দেখা', 'View combined summary'], false],
            ]],
            // Batch 7 (MS5): the AI assistant (M36.02 entry drafts, M36.07 usage).
            'ai.assistant' => [['AI সহকারী', 'AI assistant'], 'M36', [
                'ai.assistant.entry.create' => [['বলে বা লিখে AI-খসড়া বানানো', 'Make AI entry drafts'], false],
                'ai.assistant.entry.view' => [['নিজের AI-খসড়ার তালিকা দেখা', 'See own AI drafts'], false],
                'ai.assistant.question.create' => [['হিসাব নিয়ে প্রশ্ন করা (উত্তরে শুধু যা দেখার অনুমতি আছে)', 'Ask questions about the books (answers only with what they may see)'], false],
                'ai.assistant.usage.view' => [['AI-এর ব্যবহার দেখা', 'View AI usage'], false],
                'ai.assistant.usage.view_members' => [['সদস্যদের AI ব্যবহার দেখা', 'View AI usage by member'], false],
            ]],
            'core.document' => [['কাগজপত্র ও ছবি', 'Documents and photos'], 'M34', [
                'core.document.document.view' => [['কাগজপত্র দেখা', 'View documents'], false],
                'core.document.document.create' => [['কাগজপত্র যোগ', 'Add documents'], false],
                'core.document.document.update' => [['কাগজপত্রের তথ্য বদলানো', 'Change document details'], false],
                'core.document.document.delete' => [['কাগজপত্র মুছে ফেলা', 'Delete documents'], false],
                // Batch 51: not in any ready-made role, the owner gives it.
                'core.document.identity.view' => [['কাগজপত্রে রাখা এনআইডি, পাসপোর্ট, জন্ম নিবন্ধন ও ভিসার কপি দেখা', 'See copies of NID, passport, birth certificate and visa among the documents'], false],
            ]],
            // Batch 18: QR codes and their public pages (M35.01 to M35.03).
            'core.qr' => [['QR কোড ও পাবলিক পাতা', 'QR codes and public pages'], 'M35', [
                'core.qr.code.view' => [['QR কোড ও কতবার খোলা হয়েছে দেখা', 'View QR codes and how often they were opened'], false],
                'core.qr.code.create' => [['QR কোড বানানো', 'Make QR codes'], false],
                'core.qr.code.update' => [['পাতায় কী দেখাবে বদল, কোড বন্ধ বা নতুন করা', 'Change what pages show, switch codes off or make new ones'], false],
                'core.qr.code.print' => [['QR স্টিকার প্রিন্ট', 'Print QR stickers'], false],
                'core.qr.contact.update' => [['QR পাতায় মালিকের মোবাইল ও ঠিকানা দেখানো', 'Show the owner\'s mobile and address on QR pages'], true],
                'core.qr.consent.update' => [['খামারের নাম দেখানোর অনুমতি দেওয়া বা ফিরিয়ে নেওয়া', 'Agree to show the farm\'s name, or take it back'], true],
                // Batch 23 (M35.04): what people write from the page behind a code, without a name.
                'core.qr.message.view' => [['QR পাতা থেকে আসা বার্তা দেখা', 'View messages sent from QR pages'], false],
                'core.qr.message.manage' => [['QR বার্তার উত্তর, বন্ধ করা ও রিপোর্ট', 'Answer, close and report messages from QR pages'], false],
            ]],
            // Batch 3 (MS2): assets, operations, farm, crop cycles, labour and machinery, harvest.
            'core.asset' => [['সম্পদ', 'Assets'], 'M33', [
                'core.asset.asset.view' => [['সম্পদ দেখা', 'View assets'], false],
                'core.asset.asset.create' => [['সম্পদ যোগ', 'Add assets'], false],
                'core.asset.asset.update' => [['সম্পদ বদলানো ও বন্ধ করা', 'Change and close assets'], false],
                'core.asset.asset.delete' => [['সম্পদ মুছে ফেলা', 'Delete assets'], true],
                // Batch 21: service of assets (M33.03), who has an asset (M33.04).
                'core.asset.service.view' => [['সম্পদের সার্ভিস ও মেরামতের দিন দেখা', 'View service days of assets'], false],
                'core.asset.service.manage' => [['সার্ভিসের নিয়ম লেখা, বদল ও বন্ধ করা', 'Write, change and stop service plans'], false],
                'core.asset.service.record' => [['সার্ভিস হয়েছে লেখা, কিমি বা ঘণ্টা লেখা', 'Record a service done, write km or hours'], false],
                // Batch 25 (M33.05): what assets lose in value, and selling or giving one up.
                'core.asset.depreciation.view' => [['সম্পদের অবচয় ও বইয়ের দাম দেখা', 'View depreciation and book value'], false],
                'core.asset.depreciation.manage' => [['অবচয়ের নিয়ম ও সম্পদের দাম খাতায় তোলা', 'Set depreciation and put the cost of assets in the books'], false],
                'core.asset.depreciation.post' => [['অবচয় খাতায় লেখা, বাতিল, সম্পদ বিক্রি বা বাদ দেওয়া', 'Post or reverse depreciation, sell or give up an asset'], false],
                'core.asset.holder.view' => [['কোন সম্পদ কার কাছে দেখা', 'View who has which asset'], false],
                'core.asset.holder.manage' => [['সম্পদ কারো দায়িত্বে দেওয়া ও ফেরত নেওয়া', 'Give assets into somebody\'s care and take them back'], false],
            ]],
            'core.operation' => [['কাজের পরিকল্পনা ও রিমাইন্ডার', 'Plans and reminders'], 'M41', [
                'core.operation.reminder.view' => [['রিমাইন্ডার দেখা', 'View reminders'], false],
                'core.operation.reminder.create' => [['রিমাইন্ডার যোগ', 'Add reminders'], false],
                'core.operation.reminder.update' => [['রিমাইন্ডার বদল', 'Change reminders'], false],
                'core.operation.reminder.update_own' => [['নিজের আজকের রিমাইন্ডার বদল', 'Change own reminders the same day'], false],
            ]],
            'agri.farm' => [['খামার ও জমি', 'Farm and land'], 'M05', [
                'agri.farm.farm.view' => [['খামারের তথ্য দেখা', 'View the farm'], false],
                'agri.farm.farm.update' => [['খামারের তথ্য বদলানো', 'Change the farm'], false],
                'agri.farm.plot.view' => [['জমি দেখা', 'View plots'], false],
                'agri.farm.plot.create' => [['জমি যোগ', 'Add plots'], false],
                'agri.farm.plot.update' => [['জমি বদলানো ও বন্ধ করা', 'Change and close plots'], false],
                'agri.farm.plot.delete' => [['জমি মুছে ফেলা', 'Delete plots'], true],
                'agri.farm.plot.export' => [['জমির তালিকা Excel', 'Export plots'], false],
                'agri.farm.lease.view' => [['লিজের শর্ত দেখা', 'View lease terms'], false],
                'agri.farm.lease.create' => [['লিজের খাজনা যোগ', 'Add lease rent'], false],
                'agri.farm.lease.update' => [['লিজ বদলানো, নবায়ন, ফেরত', 'Change, renew, return leases'], false],
                'agri.farm.lease.export' => [['লিজ Excel', 'Export leases'], false],
            ]],
            'agri.crop_cycle' => [['ফসলের চক্র ও মাঠের কাজ', 'Crop cycles and field work'], 'M06', [
                'agri.crop_cycle.cycle.view' => [['ফসলের চক্র দেখা', 'View crop cycles'], false],
                'agri.crop_cycle.cycle.create' => [['ফসলের চক্র যোগ', 'Add crop cycles'], false],
                'agri.crop_cycle.cycle.update' => [['ফসলের চক্র বদল ও ধাপ বদল', 'Change crop cycles and their stage'], false],
                'agri.crop_cycle.cycle.update_own' => [['নিজের আজকের চক্র বদল', 'Change own crop cycles the same day'], false],
                'agri.crop_cycle.cycle.delete' => [['ফসলের চক্র মুছে ফেলা', 'Delete crop cycles'], false],
                'agri.crop_cycle.cycle.reverse' => [['শেষ হওয়া চক্র আবার খোলা', 'Reopen a finished crop cycle'], true],
                'agri.crop_cycle.cycle.export' => [['ফসলের চক্র প্রিন্ট বা Excel', 'Print or export crop cycles'], false],
                'agri.crop_cycle.activity.view' => [['মাঠের কাজ দেখা', 'View field work'], false],
                'agri.crop_cycle.activity.create' => [['মাঠের কাজ লেখা', 'Record field work'], false],
                'agri.crop_cycle.activity.update' => [['মাঠের কাজ বদল', 'Change field work'], false],
                'agri.crop_cycle.activity.update_own' => [['নিজের আজকের কাজ বদল', 'Change own field work the same day'], false],
                'agri.crop_cycle.activity.reverse' => [['মাঠের কাজ বাতিল', 'Cancel field work'], false],
                'agri.crop_cycle.activity.export' => [['মাঠের কাজ প্রিন্ট বা Excel', 'Print or export field work'], false],
                'agri.crop_cycle.schedule.view' => [['ফসলের ক্যালেন্ডার দেখা', 'View crop calendars'], false],
                'agri.crop_cycle.schedule.create' => [['ফসলের ক্যালেন্ডার যোগ', 'Add crop calendars'], false],
                'agri.crop_cycle.schedule.update' => [['ফসলের ক্যালেন্ডার বদল', 'Change crop calendars'], false],
                'agri.crop_cycle.schedule.update_own' => [['নিজের আজকের ক্যালেন্ডার বদল', 'Change own calendar entries the same day'], false],
                'agri.crop_cycle.schedule.export' => [['ফসলের ক্যালেন্ডার প্রিন্ট বা Excel', 'Print or export crop calendars'], false],
            ]],
            'agri.labor' => [['মজুর ও যন্ত্র', 'Labour and machinery'], 'M07', [
                'agri.labor.worker.view' => [['শ্রমিক দেখা', 'View workers'], false],
                'agri.labor.worker.create' => [['শ্রমিক যোগ', 'Add workers'], false],
                'agri.labor.worker.update' => [['শ্রমিক বদল বা বাদ রাখা', 'Edit or archive workers'], false],
                'agri.labor.worker.export' => [['শ্রমিকের তালিকা প্রিন্ট বা Excel', 'Print or export workers'], false],
                'agri.labor.attendance.view' => [['হাজিরা দেখা', 'View attendance'], false],
                'agri.labor.attendance.create' => [['হাজিরা লেখা', 'Record attendance'], false],
                'agri.labor.attendance.update' => [['হাজিরা বদল', 'Edit attendance'], false],
                'agri.labor.attendance.update_own' => [['নিজের আজকের হাজিরা বদল', 'Edit own attendance the same day'], false],
                'agri.labor.attendance.reverse' => [['হাজিরা বাতিল', 'Cancel attendance'], false],
                'agri.labor.attendance.export' => [['হাজিরা প্রিন্ট বা Excel', 'Print or export attendance'], false],
                'agri.labor.wage.view' => [['মজুরি ও মজুরির খাতা দেখা', 'View wages and the wage register'], false],
                'agri.labor.wage.pay' => [['মজুরি দেওয়া', 'Pay wages'], false],
                'agri.labor.wage.reverse' => [['মজুরি দেওয়া বাতিল', 'Reverse a wage payment'], false],
                'agri.labor.wage.export' => [['মজুরির খাতা প্রিন্ট বা Excel', 'Print or export wages'], false],
                // Batch 50 (M07.03).
                'agri.labor.advance.create' => [['শ্রমিককে অগ্রিম দেওয়া ও ফেরত নেওয়া', 'Give advances to workers and record returns'], false],
                'agri.labor.advance.reverse' => [['শ্রমিকের অগ্রিম বাতিল', 'Reverse advances and returns'], false],
                'agri.labor.machine.view' => [['যন্ত্রপাতি দেখা', 'View machinery'], false],
                'agri.labor.machine.create' => [['যন্ত্র যোগ', 'Add machines'], false],
                'agri.labor.machine.update' => [['যন্ত্র বদল', 'Edit machines'], false],
                'agri.labor.machine.export' => [['যন্ত্রের তালিকা প্রিন্ট বা Excel', 'Print or export machinery'], false],
                'agri.labor.machine_use.view' => [['যন্ত্রের ব্যবহার, ভাড়া ও খরচ দেখা', 'View machine use, hire and costs'], false],
                'agri.labor.machine_use.create' => [['যন্ত্রের ব্যবহার, ভাড়া ও খরচ লেখা', 'Record machine use, hire and costs'], false],
                'agri.labor.machine_use.update' => [['যন্ত্রের ব্যবহার বদল', 'Edit machine use'], false],
                'agri.labor.machine_use.update_own' => [['নিজের আজকের যন্ত্র ব্যবহার বদল', 'Edit own machine use the same day'], false],
                'agri.labor.machine_use.reverse' => [['যন্ত্রের ভাড়া ও খরচ বাতিল', 'Cancel machine hire and costs'], false],
                'agri.labor.machine_use.export' => [['যন্ত্রের ব্যবহার প্রিন্ট বা Excel', 'Print or export machine use'], false],
            ]],
            // Batch 18: employees and attendance (M79.01, M79.02). An employee with a login sees his own page without any of these.
            'hr' => [['কর্মচারী ও হাজিরা', 'Employees and attendance'], 'M79', [
                'hr.employee.view' => [['কর্মচারীর তথ্য দেখা', 'View employees'], false],
                'hr.employee.manage' => [['কর্মচারী যোগ ও বদল', 'Add and change employees'], false],
                'hr.employee.nid' => [['কর্মচারীর পুরো NID নম্বর দেখা', 'See the whole NID number of employees'], false],
                'hr.attendance.view' => [['কর্মচারীর হাজিরা দেখা', 'View attendance of employees'], false],
                'hr.attendance.manage' => [['হাজিরা লেখা, ঠিক করা ও মাস বন্ধ করা', 'Write and correct attendance, close a month'], false],
                // Batch 19: pay, payslips and bonuses (M79.04 to M79.09); only to whom the owner gives it.
                'hr.salary.view' => [['কর্মচারীর বেতন, অগ্রিম ও দেনা-পাওনা দেখা', 'View pay, advances and what employees are owed'], false],
                'hr.salary.manage' => [['বেতন ঠিক করা ও মাসের বেতন হিসাব করা', 'Write pay, make the salary of a month'], false],
                'hr.salary.approve' => [['বেতন অনুমোদন করা ও ফেরত নেওয়া', 'Approve salaries and take them back'], false],
                'hr.salary.pay' => [['কর্মচারীকে বেতন ও অগ্রিম দেওয়া', 'Pay employees and give advances'], false],
                // Batch 26: tax on salary, provident fund, gratuity (M79.10); leaving a job (M79.11); only to whom the owner gives it.
                'hr.fund.view' => [['বেতনের কর, ভবিষ্য তহবিল ও গ্র্যাচুইটি দেখা', 'View salary tax, provident fund and gratuity'], false],
                'hr.fund.manage' => [['কর, ভবিষ্য তহবিল ও গ্র্যাচুইটির নিয়ম ঠিক করা', 'Set the rules of tax, provident fund and gratuity'], false],
                'hr.fund.pay' => [['কাটা কর জমা ও তহবিলের টাকা দেওয়া লেখা', 'Record tax deposited and money paid out of the funds'], false],
                'hr.leaving.view' => [['চাকরি শেষের হিসাব ও সনদ দেখা', 'View final settlements and certificates'], false],
                'hr.leaving.manage' => [['চাকরি শেষের হিসাব ও অভিজ্ঞতার সনদ তৈরি', 'Make final settlements and certificates'], false],
                'hr.leaving.approve' => [['চাকরি শেষের হিসাব অনুমোদন, টাকা দেওয়া ও বাতিল', 'Approve, pay and reverse final settlements'], false],
                // Batch 19: leave (M79.03).
                'hr.leave.view' => [['কর্মচারীর ছুটি, কারণ ও বাকি দেখা', 'View leave of employees, why and what is left'], false],
                'hr.leave.manage' => [['ছুটি লেখা, মঞ্জুর করা ও তুলে নেওয়া', 'Write, approve and take back leave'], false],
            ]],
            // Batch 21: vehicles, drivers, duty and papers (M37); the daily deposit (M38).
            'transport.vehicle' => [['গাড়ি ও চালক', 'Vehicles and drivers'], 'M37', [
                'transport.vehicle.vehicle.view' => [['গাড়ি ও গাড়ির কাগজ দেখা', 'View vehicles and their papers'], false],
                'transport.vehicle.vehicle.manage' => [['গাড়ি যোগ ও বদল', 'Add and change vehicles'], false],
                'transport.vehicle.driver.view' => [['চালকের তথ্য দেখা', 'View drivers'], false],
                'transport.vehicle.driver.manage' => [['চালক যোগ ও বদল', 'Add and change drivers'], false],
                'transport.vehicle.driver.kyc' => [['চালকের পুরো NID, লাইসেন্স নম্বর ও কাগজের ছবি দেখা', 'See whole NID and licence numbers and pictures of papers of drivers'], false],
                'transport.vehicle.duty.view' => [['কে কোন গাড়ি চালায় দেখা', 'View who drives which vehicle'], false],
                'transport.vehicle.duty.manage' => [['চালককে গাড়ি ও শিফট দেওয়া', 'Give drivers vehicles and shifts'], false],
                // Batch 24: parts and repairs (M37.05), accidents and fines and the driver's part of them (M37.06).
                'transport.vehicle.cost.view' => [['গাড়ির মেরামত, parts ও খরচ দেখা', 'View repairs, parts and costs of vehicles'], false],
                'transport.vehicle.cost.manage' => [['গাড়ির মেরামত ও parts লেখা, বাতিল', 'Record and cancel repairs and parts'], false],
                'transport.vehicle.incident.view' => [['গাড়ির দুর্ঘটনা ও জরিমানা দেখা', 'View accidents and fines'], false],
                'transport.vehicle.incident.manage' => [['দুর্ঘটনা ও জরিমানা লেখা, খরচ ও ছবি', 'Record accidents and fines, their cost and photos'], false],
                'transport.vehicle.incident.charge' => [['দুর্ঘটনা বা জরিমানার টাকা চালকের নামে লেখা', 'Put the cost of an accident or fine on the driver'], false],
            ]],
            'transport.collection' => [['চালকের দৈনিক জমা', 'Daily deposit of drivers'], 'M38', [
                'transport.collection.deposit.view' => [['দৈনিক জমা দেখা', 'View daily deposits'], false],
                'transport.collection.deposit.create' => [['দৈনিক জমা লেখা, গাড়ি চলেনি লেখা', 'Record daily deposits and days a vehicle stood'], false],
                'transport.collection.deposit.reverse' => [['জমা বাতিল', 'Reverse a deposit'], false],
                'transport.collection.target.view' => [['চালকের দৈনিক জমার অঙ্ক দেখা', 'View daily targets'], false],
                'transport.collection.target.manage' => [['চালকের দৈনিক জমার অঙ্ক ঠিক করা', 'Set daily targets'], false],
                // Batch 22: letting a driver off, giving up what will never come (M38.04); entries written later than their day (M38.05).
                'transport.collection.waiver.create' => [['চালকের বাকিতে ছাড় দেওয়া', 'Let a driver off part of the dues'], false],
                'transport.collection.write_off.create' => [['চালকের বাকি আদায়-অযোগ্য ঘোষণা', 'Write off dues of a driver'], false],
                'transport.collection.backdated.view' => [['পেছনের তারিখের এন্ট্রি দেখা', 'View entries written later than their day'], false],
                // Batch 24 (M38.06): the driver sees the own account, once the business opened it.
                'transport.collection.driver_view.manage' => [['চালককে নিজের হিসাব দেখতে দেওয়া বা বন্ধ করা', 'Let a driver see the own account, or stop it'], false],
            ]],
            // Batch 24 (M39): vehicles rented out, and trips of trucks and buses.
            'transport.rental' => [['গাড়ি ভাড়া', 'Renting out vehicles'], 'M39', [
                'transport.rental.booking.view' => [['ভাড়ার বুকিং দেখা', 'View rental bookings'], false],
                'transport.rental.booking.manage' => [['ভাড়ার বুকিং লেখা, বদল, বাতিল ও বিল করা', 'Make, change and cancel rental bookings and their bills'], false],
                'transport.rental.handover.manage' => [['গাড়ি দেওয়া ও ফেরত নেওয়া লেখা', 'Record handing over and taking back a vehicle'], false],
                'transport.rental.money.take' => [['ভাড়ার টাকা, অগ্রিম ও জামানত নেওয়া', 'Take rent, advances and security deposits'], false],
                'transport.rental.money.reverse' => [['ভাড়ার টাকা বা বিল বাতিল', 'Reverse rent money or a bill'], false],
                'transport.rental.deposit.return' => [['জামানত ফেরত দেওয়া বা কাটা', 'Give back a security deposit or take from it'], false],
                'transport.rental.settings.manage' => [['ভাড়ার নিয়ম ও গাড়ির ভাড়ার হার ঠিক করা', 'Set rental rules and rates of vehicles'], false],
            ]],
            'transport.trip' => [['ট্রাক ও বাসের ট্রিপ', 'Trips of trucks and buses'], 'M39', [
                'transport.trip.trip.view' => [['ট্রিপ, খরচ ও লাভ দেখা', 'View trips, their cost and profit'], false],
                'transport.trip.trip.manage' => [['ট্রিপ লেখা, বদল, শেষ ও বাতিল', 'Record, change, finish and cancel trips'], false],
                'transport.trip.money.take' => [['ট্রিপের টাকা নেওয়া ও খরচ লেখা', 'Take money and record costs of a trip'], false],
                'transport.trip.money.reverse' => [['ট্রিপের টাকা বা খরচ বাতিল', 'Reverse money or costs of a trip'], false],
            ]],
            // Batch 25 (M40.02): fuel and how far a vehicle goes on it.
            'transport.fleet' => [['গাড়ির তেল ও মাইলেজ', 'Fuel and mileage of vehicles'], 'M40', [
                'transport.fleet.fuel.view' => [['তেলের খাতা ও মাইলেজ দেখা', 'View fuel and mileage'], false],
                'transport.fleet.fuel.create' => [['তেল ভরা লেখা', 'Record fuel'], false],
                'transport.fleet.fuel.reverse' => [['তেলের এন্ট্রি বাতিল', 'Reverse a fuel entry'], false],
                'transport.fleet.fuel.manage' => [['কোন গাড়ি কত চলার কথা ও সতর্কতার নিয়ম ঠিক করা', 'Set how far each vehicle should go and when to warn'], false],
            ]],
            // Batch 26 (M40.03): the day's sheet of a city bus, tickets, and the income shared among owners.
            'transport.city_bus' => [['সিটি বাস', 'City bus'], 'M40', [
                'transport.city_bus.sheet.view' => [['বাসের দৈনিক হিসাব দেখা', 'View the daily sheets of buses'], false],
                'transport.city_bus.sheet.create' => [['ট্রিপ, টিকিট বিক্রি ও দিনের খরচ লেখা', 'Record rounds, tickets and costs of the day'], false],
                'transport.city_bus.sheet.close' => [['দিনের হিসাব মেলানো ও বন্ধ করা, বন্ধ হিসাব খোলা', 'Settle and close a day, open it again'], false],
                'transport.city_bus.share.view' => [['মালিকদের ভাগ ও পাওনা দেখা', 'View shares and dues of owners'], false],
                'transport.city_bus.share.manage' => [['মালিক, ভাগ ও রুট ঠিক করা, আয় ভাগ করা', 'Set owners, shares and routes, share the income'], false],
                'transport.city_bus.share.pay' => [['মালিককে টাকা দেওয়া ও বাতিল', 'Pay owners and take a payment back'], false],
            ]],
            // Batch 26 (M40.04): a garage that charges batteries of auto-rickshaws and other vehicles.
            'transport.charging' => [['চার্জিং গ্যারেজ', 'Charging garage'], 'M40', [
                'transport.charging.log.view' => [['চার্জের খাতা, বিল ও বাকি দেখা', 'View charging, bills and dues'], false],
                'transport.charging.log.create' => [['চার্জ লেখা ও টাকা নেওয়া', 'Record charging and take money'], false],
                'transport.charging.log.reverse' => [['চার্জের বিল বা টাকা বাতিল', 'Reverse a bill or payment'], false],
                'transport.charging.setup.manage' => [['গ্রাহক, দর ও নিয়ম ঠিক করা', 'Set customers, rates and rules'], false],
            ]],
            // Batch 26 (M42): a salon or beauty parlour.
            'service.salon' => [['সেলুন ও পার্লার', 'Salon and parlour'], 'M42', [
                'service.salon.service.view' => [['সেবা ও দাম দেখা', 'View services and prices'], false],
                'service.salon.service.manage' => [['সেবা, দাম, কর্মী ও সময় ঠিক করা', 'Set services, prices, staff and hours'], false],
                'service.salon.appointment.view' => [['অ্যাপয়েন্টমেন্ট ও সিরিয়াল দেখা', 'View appointments and the queue'], false],
                'service.salon.appointment.manage' => [['অ্যাপয়েন্টমেন্ট ও সিরিয়াল লেখা, বদল ও বাতিল', 'Record, change and cancel appointments'], false],
                'service.salon.bill.view' => [['সেবার বিল দেখা', 'View service bills'], false],
                'service.salon.bill.create' => [['সেবার বিল করা', 'Make service bills'], false],
                'service.salon.package.view' => [['প্যাকেজ ও মেম্বারশিপ কার্ড দেখা', 'View packages and membership cards'], false],
                'service.salon.package.sell' => [['প্যাকেজ ও কার্ড বিক্রি করা', 'Sell packages and cards'], false],
                'service.salon.package.manage' => [['প্যাকেজ ও কার্ডের নিয়ম, ফেরত ও বাতিল', 'Set packages and cards, refund and cancel'], false],
                'service.salon.commission.view' => [['সব কর্মীর কমিশন দেখা', 'View the commission of all staff'], false],
                'service.salon.commission.manage' => [['কমিশনের হার ঠিক করা ও মাস বন্ধ করা', 'Set commission and close a month'], false],
                'service.salon.commission.pay' => [['কর্মীকে কমিশন দেওয়া', 'Pay commission'], false],
                'service.salon.supply.view' => [['কসমেটিক্সের ব্যবহার দেখা', 'View cosmetics used'], false],
                'service.salon.supply.create' => [['সেবায় ব্যবহার করা কসমেটিক্স লেখা', 'Record cosmetics used on customers'], false],
                'service.salon.customer.view' => [['গ্রাহকের সেবার ইতিহাস দেখা', 'View the history of customers'], false],
                'service.salon.customer.manage' => [['গ্রাহকের পছন্দ ও নোট লেখা', 'Write preferences and notes of customers'], false],
                'service.salon.reminder.manage' => [['গ্রাহককে মনে করানোর নিয়ম ও SMS', 'Set reminders and SMS to customers'], false],
            ]],
            // Batch 27 (M43): a laundry or dry cleaner.
            'service.laundry' => [['লন্ড্রি', 'Laundry'], 'M43', [
                'service.laundry.price.view' => [['কাপড় ধোয়ার দাম দেখা', 'View prices of the laundry'], false],
                'service.laundry.price.manage' => [['দাম, জরুরি চার্জ ও নিয়ম ঠিক করা', 'Set prices, express charges and rules'], false],
                'service.laundry.order.view' => [['কাপড়ের অর্ডার ও ট্যাগ দেখা', 'View orders and tags'], false],
                'service.laundry.order.create' => [['কাপড় নেওয়া ও অর্ডার লেখা', 'Take in clothes and write orders'], false],
                'service.laundry.order.manage' => [['অর্ডার বদল ও বাতিল', 'Change and cancel orders'], false],
                'service.laundry.work.manage' => [['কাজের ধাপ এগিয়ে নেওয়া', 'Move orders through the steps of the work'], false],
                'service.laundry.trip.view' => [['কাপড় আনা ও পৌঁছে দেওয়া দেখা', 'View pickups and deliveries'], false],
                'service.laundry.trip.manage' => [['কাপড় আনা ও পৌঁছে দেওয়া লেখা', 'Record pickups and deliveries'], false],
                'service.laundry.bill.view' => [['লন্ড্রির বিল ও অগ্রিম দেখা', 'View bills and advances'], false],
                'service.laundry.bill.create' => [['বিল করা ও টাকা নেওয়া', 'Make bills and take money'], false],
                'service.laundry.claim.view' => [['ক্ষতিপূরণের দাবি দেখা', 'View claims for lost or spoilt clothes'], false],
                'service.laundry.claim.manage' => [['ক্ষতিপূরণ ঠিক করা, দেওয়া ও বাতিল', 'Settle, pay and take back compensation'], false],
                'service.laundry.sms.manage' => [['গ্রাহককে SMS-এর নিয়ম ঠিক করা', 'Set SMS to customers'], false],
            ]],
            // Batch 27 (M44): a travel agency, Hajj and Umrah.
            'service.travel' => [['ট্রাভেল এজেন্সি', 'Travel agency'], 'M44', [
                'service.travel.package.view' => [['প্যাকেজ ও গ্রুপ দেখা', 'View packages and groups'], false],
                'service.travel.package.manage' => [['প্যাকেজ, দাম, তারিখ ও আসন ঠিক করা', 'Set packages, prices, dates and seats'], false],
                'service.travel.traveller.view' => [['যাত্রীর নাম ও কাগজের মেয়াদ দেখা', 'View travellers and when their papers end'], false],
                'service.travel.traveller.manage' => [['যাত্রী ও তাঁর কাগজ লেখা', 'Record travellers and their papers'], false],
                'service.travel.traveller.reveal' => [['পুরো পাসপোর্ট নম্বর ও কাগজের ছবি দেখা', 'See whole passport numbers and pictures of papers'], false],
                'service.travel.booking.view' => [['বুকিং ও কিস্তি দেখা', 'View bookings and instalments'], false],
                'service.travel.booking.manage' => [['বুকিং লেখা ও বদল', 'Record and change bookings'], false],
                'service.travel.booking.cancel' => [['বুকিং বাতিল করা', 'Cancel bookings'], false],
                'service.travel.money.receive' => [['কিস্তির টাকা নেওয়া', 'Take instalments'], false],
                'service.travel.money.manage' => [['টাকা ফেরত, বাতিল ও যাত্রার আয় হিসাবে তোলা', 'Give money back, reverse it and take journeys into income'], false],
                'service.travel.ticket.view' => [['এয়ার টিকিটের তালিকা দেখা', 'View air tickets'], false],
                'service.travel.ticket.create' => [['এয়ার টিকিট বিক্রি লেখা', 'Record air tickets sold'], false],
                'service.travel.ticket.cost' => [['টিকিটের কেনা দাম ও লাভ দেখা', 'See the buying price and profit of tickets'], false],
                'service.travel.ticket.manage' => [['টিকিট বাতিল ও ফেরত', 'Void and refund tickets'], false],
                // Batch 28 (M44.05, M44.06).
                'service.travel.cost.view' => [['প্যাকেজের খরচ ও লাভ দেখা', 'View costs and profit of packages'], false],
                'service.travel.cost.create' => [['প্যাকেজের খরচ লেখা', 'Record costs of packages'], false],
                'service.travel.cost.manage' => [['খরচ বাতিল, ফেরত ও গ্রুপ বাতিলের হিসাব', 'Take back costs and settle cancelled groups'], false],
                'service.travel.reminder.manage' => [['যাত্রা ও কাগজের কথা মনে করানোর নিয়ম ও SMS', 'Set reminders of journeys and papers, and SMS'], false],
            ]],
            // Batch 28 (M45): a contractor.
            'service.contractor' => [['ঠিকাদারি', 'Contracting'], 'M45', [
                'service.contractor.project.view' => [['প্রকল্প ও সাইট দেখা', 'View projects and sites'], false],
                'service.contractor.project.manage' => [['প্রকল্প লেখা, বদল ও অবস্থা ঠিক করা', 'Record and change projects'], false],
                'service.contractor.cost.view' => [['সাইটের খরচ দেখা', 'View costs of sites'], false],
                'service.contractor.cost.create' => [['সাইটের খরচ লেখা', 'Record costs of sites'], false],
                'service.contractor.cost.manage' => [['সাইটের খরচ বাতিল', 'Take back costs of sites'], false],
                'service.contractor.material.view' => [['সাইটের মালামাল দেখা', 'View materials of sites'], false],
                'service.contractor.material.record' => [['মালামাল পাঠানো, ফেরত ও ব্যবহার লেখা', 'Record materials sent, returned and used'], false],
                'service.contractor.material.manage' => [['মালামালের এন্ট্রি বাতিল ও ঘাটতি মেলানো', 'Take back entries and settle shortages of materials'], false],
                'service.contractor.labour.view' => [['সাইটের হাজিরা ও মজুরি দেখা', 'View attendance and wages of sites'], false],
                'service.contractor.labour.record' => [['সাইটের হাজিরা ও সর্দারের কাজ লেখা', 'Record attendance and work of gangs'], false],
                'service.contractor.labour.pay' => [['শ্রমিক ও সর্দারকে টাকা দেওয়া', 'Pay workers and gang leaders'], false],
                'service.contractor.labour.manage' => [['শ্রমিক, দর, ঠিকা চুক্তি ও বাতিল', 'Set workers, rates and gang contracts, and take entries back'], false],
                'service.contractor.bill.view' => [['চলতি বিল, আদায় ও জামানত দেখা', 'View running bills, payments and securities'], false],
                'service.contractor.bill.create' => [['চলতি বিল লেখা', 'Record running bills'], false],
                'service.contractor.money.receive' => [['ক্লায়েন্টের টাকা নেওয়া', 'Take money of clients'], false],
                'service.contractor.money.manage' => [['বিল ও টাকা বাতিল, জামানত, VAT ও করের হিসাব', 'Take back bills and money; securities, VAT and tax'], false],
                'service.contractor.profit.view' => [['প্রকল্পের লাভ-ক্ষতি দেখা', 'View profit and loss of projects'], false],
            ]],
            // Batch 28 (M46): a printing press.
            'service.press' => [['প্রিন্টিং প্রেস', 'Printing press'], 'M46', [
                'service.press.job.view' => [['ছাপার কাজের অর্ডার দেখা', 'View printing jobs'], false],
                'service.press.job.create' => [['ছাপার কাজের অর্ডার লেখা', 'Record printing jobs'], false],
                'service.press.job.manage' => [['কাজ বদল, অবস্থা ও বাতিল', 'Change, move and cancel jobs'], false],
                'service.press.estimate.view' => [['দামের হিসাব দেখা', 'View estimates'], false],
                'service.press.estimate.create' => [['দামের হিসাব করা ও কোটেশন বানানো', 'Make estimates and quotations'], false],
                'service.press.estimate.cost' => [['খরচ ও লাভের অংশ দেখা', 'See the cost and the profit in an estimate'], false],
                'service.press.rate.manage' => [['কাগজ, প্লেট, কালি ও মজুরির দর ঠিক করা', 'Set rates of paper, plates, ink and labour'], false],
                // Batch 29 (M46.03 to M46.05).
                'service.press.step.manage' => [['ছাপার ধাপ এগিয়ে নেওয়া', 'Move jobs through the steps of the work'], false],
                'service.press.proof.manage' => [['প্রুফ দেওয়া ও গ্রাহকের সম্মতি লেখা', 'Record proofs and what the customer said'], false],
                'service.press.delivery.create' => [['ডেলিভারি লেখা ও চালান', 'Record deliveries and print slips'], false],
                'service.press.delivery.manage' => [['ডেলিভারি বাতিল', 'Take back deliveries'], false],
                'service.press.stock.view' => [['কাগজ ও কালির স্টক দেখা', 'View stock of paper and ink'], false],
                'service.press.stock.record' => [['কাজে লাগা কাগজ ও কালি লেখা', 'Record paper and ink used'], false],
                'service.press.stock.manage' => [['কাগজ-কালির লেখা বাতিল', 'Take back records of paper and ink'], false],
                'service.press.outside.view' => [['বাইরে দেওয়া কাজ দেখা', 'View work given outside'], false],
                'service.press.outside.create' => [['বাইরে কাজ দেওয়া ও ফেরত নেওয়া লেখা', 'Record work given outside and taken back'], false],
                'service.press.outside.bill' => [['বাইরের কাজের দাম, বিল ও দেনা', 'Prices, bills and dues of work done outside'], false],
            ]],
            // Batch 29 (M47): a freelancer or an IT agency.
            'service.freelance' => [['ফ্রিল্যান্স ও আইটি এজেন্সি', 'Freelance and IT agency'], 'M47', [
                'service.freelance.project.view' => [['ক্লায়েন্ট ও প্রকল্প দেখা', 'View clients and projects'], false],
                'service.freelance.project.manage' => [['প্রকল্প, দাম ও অবস্থা ঠিক করা', 'Record and change projects, prices and states'], false],
                'service.freelance.time.record' => [['নিজের কাজের সময় লেখা', 'Record own hours'], false],
                'service.freelance.time.manage' => [['সবার কাজের সময় দেখা, বদল ও অনুমোদন', 'See, change and approve the hours of all'], false],
                'service.freelance.invoice.view' => [['ইনভয়েস ও পাওনা দেখা', 'View invoices and dues'], false],
                'service.freelance.invoice.create' => [['ইনভয়েস বানানো ও পাঠানো', 'Make and send invoices'], false],
                'service.freelance.money.receive' => [['ক্লায়েন্টের টাকা ও ডলার নেওয়া লেখা', 'Record money of clients'], false],
                'service.freelance.money.manage' => [['ইনভয়েস ও টাকা বাতিল, ওয়ালেট, দর ও টাকা তোলা', 'Take back invoices and money; wallets, rates and withdrawals'], false],
                'service.freelance.wallet.view' => [['মার্কেটপ্লেস, ওয়ালেট ও ফি দেখা', 'View marketplaces, wallets and fees'], false],
                'service.freelance.team.view' => [['টিমের পারিশ্রমিক দেখা', 'View what the team earned'], false],
                'service.freelance.team.manage' => [['টিমের কাজ ও পারিশ্রমিক লেখা, বদল ও বাতিল', 'Record, change and take back work and pay of the team'], false],
                'service.freelance.team.pay' => [['টিমকে টাকা দেওয়া', 'Pay the team'], false],
                'service.freelance.renewal.view' => [['ডোমেইন ও হোস্টিং রিনিউ দেখা', 'View renewals of domains and hosting'], false],
                'service.freelance.renewal.manage' => [['ডোমেইন ও হোস্টিং লেখা ও রিনিউ করা', 'Record and renew domains and hosting'], false],
                'service.freelance.profit.view' => [['প্রকল্পের লাভ ও বিদেশি আয়ের তালিকা দেখা', 'View profit of projects and the list of foreign earnings'], false],
            ]],
            // Batch 29 (M48): a mosque.
            'community.mosque' => [['মসজিদ', 'Mosque'], 'M48', [
                'community.mosque.committee.view' => [['কমিটি দেখা', 'View the committee'], false],
                'community.mosque.committee.manage' => [['কমিটি ও পদ ঠিক করা', 'Set the committee and its posts'], false],
                'community.mosque.member.view' => [['সদস্যের তালিকা দেখা', 'View members'], false],
                'community.mosque.member.manage' => [['সদস্য লেখা ও বদল', 'Record and change members'], false],
                'community.mosque.donor.view' => [['দাতার তালিকা দেখা', 'View donors'], false],
                'community.mosque.donor.manage' => [['দাতা লেখা, বদল ও নাম দেখানোর সম্মতি', 'Record and change donors and their consent to be named'], false],
                // Batch 30 (M48.02 to M48.07).
                'community.mosque.donation.view' => [['দান ও চাঁদা দেখা', 'View donations and subscriptions'], false],
                'community.mosque.donation.record' => [['দান, চাঁদা ও দানবাক্স লেখা, রসিদ দেওয়া', 'Record donations, subscriptions and boxes, give receipts'], false],
                'community.mosque.donation.manage' => [['দান বাতিল ও চাঁদার হার ঠিক করা', 'Take back donations and set subscriptions'], false],
                'community.mosque.pay.view' => [['ইমাম, মুয়াজ্জিন ও খাদেমের বেতন দেখা', 'View pay of the imam, muazzin and khadem'], false],
                'community.mosque.pay.manage' => [['বেতন ঠিক করা, মাসের বেতন লেখা ও দেওয়া', 'Set pay, write the pay of a month and pay it'], false],
                'community.mosque.cost.view' => [['মসজিদের খরচ ও নির্মাণ কাজ দেখা', 'View costs and building work'], false],
                'community.mosque.cost.record' => [['মসজিদের খরচ লেখা', 'Record costs'], false],
                'community.mosque.cost.manage' => [['নির্মাণ ও সংস্কারের কাজ ঠিক করা, খরচ বাতিল', 'Set building work and take back costs'], false],
                'community.mosque.fund.view' => [['ফান্ডের হিসাব দেখা', 'View the funds'], false],
                'community.mosque.fund.manage' => [['ফান্ড ঠিক করা ও এক ফান্ড থেকে অন্য ফান্ডে টাকা সরানো', 'Set funds and move money between them'], false],
                'community.mosque.public.prepare' => [['QR পাতার জন্য মাসের হিসাব তৈরি করা', 'Prepare the accounts of a month for the QR page'], false],
                'community.mosque.public.approve' => [['কমিটির অনুমোদন লিখে মাসের হিসাব প্রকাশ করা', 'Write down the approval of the committee and publish the accounts'], false],
                'community.mosque.asset.view' => [['মসজিদের সম্পদ ও ওয়াকফ জমি দেখা', 'View assets and waqf land'], false],
                'community.mosque.asset.manage' => [['মসজিদের সম্পদ ও ওয়াকফ জমি লেখা', 'Record assets and waqf land'], false],
                // Batch 31: meetings, shared with M49 to M51.
                'community.mosque.meeting.view' => [['সভা ও সিদ্ধান্ত দেখা', 'View meetings and decisions'], false],
                'community.mosque.meeting.manage' => [['সভা ডাকা, উপস্থিতি ও সিদ্ধান্ত লেখা', 'Call meetings, record who came and what was decided'], false],
            ]],
            // Batch 30 (M49): an association or a cooperative.
            'community.association' => [['সমিতি ও সমবায়', 'Association and cooperative'], 'M49', [
                'community.association.member.view' => [['সমিতির সদস্য ও শেয়ার দেখা', 'View members and shares'], false],
                'community.association.member.manage' => [['সদস্য লেখা, বদল ও বিদায়', 'Record, change and end members'], false],
                'community.association.share.record' => [['ভর্তি ফি ও শেয়ারের টাকা নেওয়া', 'Take admission fees and money for shares'], false],
                'community.association.share.manage' => [['ফি ও শেয়ারের নিয়ম, শেয়ার হস্তান্তর ও ফেরত', 'Set fees and shares, transfer and take back shares'], false],
                'community.association.saving.view' => [['সদস্যদের সঞ্চয় ও বাকি দেখা', 'View savings and dues of members'], false],
                'community.association.saving.record' => [['সঞ্চয় ও জরিমানা জমা নেওয়া', 'Take savings and fines'], false],
                'community.association.saving.manage' => [['সঞ্চয়ের হার, জরিমানা, ফেরত ও বাতিল', 'Set savings and fines, pay savings back and undo'], false],
                'community.association.loan.view' => [['সদস্যদের ঋণ দেখা', 'View loans of members'], false],
                'community.association.loan.record' => [['ঋণের আবেদন ও কিস্তি লেখা', 'Record loan requests and instalments'], false],
                'community.association.loan.approve' => [['ঋণ অনুমোদন', 'Approve loans'], false],
                'community.association.loan.manage' => [['ঋণের নিয়ম, টাকা দেওয়া ও বাতিল', 'Set rules of loans, pay them out and undo'], false],
                'community.association.passbook.view' => [['সদস্যের খাতা ও পাসবই দেখা', 'View accounts and passbooks of members'], false],
                'community.association.passbook.sms' => [['সদস্যকে SMS-এ হিসাব পাঠানো', 'Send statements to members by SMS'], false],
                // Batch 31 (M49.05, M49.06).
                'community.association.committee.view' => [['কমিটি দেখা', 'View the committee'], false],
                'community.association.committee.manage' => [['কমিটি ও পদ ঠিক করা', 'Set the committee and its posts'], false],
                'community.association.meeting.view' => [['সভা ও সিদ্ধান্ত দেখা', 'View meetings and decisions'], false],
                'community.association.meeting.manage' => [['সভা ডাকা, উপস্থিতি ও সিদ্ধান্ত লেখা', 'Call meetings, record who came and what was decided'], false],
                'community.association.profit.view' => [['মুনাফা বণ্টন দেখা', 'View how profit is shared'], false],
                'community.association.profit.manage' => [['মুনাফা বণ্টন ঠিক করা, লভ্যাংশ দেওয়া ও বাতিল', 'Share profit, pay it out and undo'], false],
            ]],
            // Batch 31 (M50): the association of the owners of a building.
            'community.building' => [['ফ্ল্যাট মালিক সমিতি', 'Flat owners\' association'], 'M50', [
                'community.building.flat.view' => [['ফ্ল্যাট, মালিক ও ভাড়াটিয়া দেখা', 'View flats, owners and tenants'], false],
                'community.building.flat.manage' => [['ফ্ল্যাট, মালিক ও ভাড়াটিয়া লেখা ও বদল', 'Record and change flats, owners and tenants'], false],
                'community.building.charge.view' => [['সার্ভিস চার্জ ও বাকি দেখা', 'View service charges and dues'], false],
                'community.building.charge.record' => [['সার্ভিস চার্জ ও জরিমানা জমা নেওয়া', 'Take service charges and fines'], false],
                'community.building.charge.manage' => [['সার্ভিস চার্জের হার, জরিমানা, মাফ ও বাতিল', 'Set charges and fines, let off and undo'], false],
                'community.building.cost.view' => [['ভবনের খরচ ও মেরামত দেখা', 'View costs and repairs'], false],
                'community.building.cost.record' => [['ভবনের খরচ লেখা', 'Record costs'], false],
                'community.building.cost.manage' => [['বড় মেরামত ঠিক করা ও খরচ বাতিল', 'Set big repairs and take back costs'], false],
                'community.building.fund.view' => [['রিজার্ভ ও অন্য ফান্ড দেখা', 'View the reserve and other funds'], false],
                'community.building.fund.manage' => [['ফান্ড ঠিক করা ও টাকা সরানো', 'Set funds and move money between them'], false],
                'community.building.notice.view' => [['নোটিশ ও মাসের হিসাব দেখা', 'View notices and monthly accounts'], false],
                'community.building.notice.send' => [['নোটিশ লেখা, SMS ও মাসের হিসাব পাঠানো', 'Write notices, send SMS and monthly accounts'], false],
                'community.building.committee.view' => [['কমিটি দেখা', 'View the committee'], false],
                'community.building.committee.manage' => [['কমিটি ও পদ ঠিক করা', 'Set the committee and its posts'], false],
                'community.building.meeting.view' => [['সভা ও সিদ্ধান্ত দেখা', 'View meetings and decisions'], false],
                'community.building.meeting.manage' => [['সভা ডাকা, উপস্থিতি ও সিদ্ধান্ত লেখা', 'Call meetings, record who came and what was decided'], false],
                // Batch 51 (M50.06): the gate book. The guard has only the first one.
                'community.building.visit.create' => [['গেটের খাতা লেখা: কে এলেন, কখন বের হলেন', 'Write the gate book: who came and when they left'], false],
                'community.building.visit.view' => [['গেটের খাতার আগের দিন দেখা', 'View earlier days of the gate book'], false],
                'community.building.visit.update' => [['গেটের খাতার ভুল লেখা ঠিক করা ও মুছে ফেলা', 'Correct and take away lines of the gate book'], false],
                'community.building.visit.number' => [['গেটের খাতার পুরো মোবাইল নম্বর দেখা', 'See whole mobile numbers in the gate book'], false],
                'community.building.gate.setting' => [['গেটের খাতা চালু বা বন্ধ করা, কত দিন থাকবে ঠিক করা', 'Switch the gate book on or off and set how long it is kept'], false],
            ]],
            // Batch 31 (M51): a club, an NGO or a trust.
            'community.club' => [['ক্লাব, এনজিও ও ট্রাস্ট', 'Club, NGO and trust'], 'M51', [
                'community.club.member.view' => [['সদস্যের তালিকা ও চাঁদা দেখা', 'View members and subscriptions'], false],
                'community.club.member.manage' => [['সদস্য ও চাঁদার হার লেখা ও বদল', 'Record members and set subscriptions'], false],
                'community.club.donor.view' => [['দাতার তালিকা দেখা', 'View donors'], false],
                'community.club.donor.manage' => [['দাতা লেখা ও বদল', 'Record and change donors'], false],
                'community.club.gift.view' => [['দান ও অনুদান দেখা', 'View donations and grants'], false],
                'community.club.gift.record' => [['চাঁদা, দান ও অনুদান নেওয়া, রসিদ দেওয়া', 'Take subscriptions, donations and grants, give receipts'], false],
                'community.club.gift.manage' => [['অনুদানের শর্ত ঠিক করা, দান বাতিল', 'Set terms of grants and take back donations'], false],
                'community.club.program.view' => [['প্রকল্প, অনুষ্ঠান ও খরচ দেখা', 'View projects, events and costs'], false],
                'community.club.program.record' => [['প্রকল্প ও অনুষ্ঠানের খরচ লেখা', 'Record costs of projects and events'], false],
                'community.club.program.manage' => [['প্রকল্প ও অনুষ্ঠান ঠিক করা, খরচ বাতিল', 'Set projects and events and take back costs'], false],
                // Batch 32 (M51.04, M51.05).
                'community.club.fund.view' => [['ফান্ড ও ফান্ডের হিসাব দেখা', 'View funds and their accounts'], false],
                'community.club.fund.manage' => [['ফান্ড ঠিক করা ও টাকা সরানো', 'Set funds and move money between them'], false],
                'community.club.report.view' => [['বার্ষিক প্রতিবেদন দেখা', 'View the annual report'], false],
                'community.club.report.manage' => [['বার্ষিক প্রতিবেদন লেখা ও অডিটের ফাইল নামানো', 'Write the annual report and download the files for the auditor'], false],
                'community.club.committee.view' => [['কমিটি দেখা', 'View the committee'], false],
                'community.club.committee.manage' => [['কমিটি ও পদ ঠিক করা', 'Set the committee and its posts'], false],
                'community.club.meeting.view' => [['সভা ও সিদ্ধান্ত দেখা', 'View meetings and decisions'], false],
                'community.club.meeting.manage' => [['সভা ডাকা, উপস্থিতি ও সিদ্ধান্ত লেখা', 'Call meetings, record who came and what was decided'], false],
            ]],
            // Batch 32 (M52): the own book of a person; a family uses it too.
            'home.personal' => [['নিজের হিসাব', 'Personal finance'], 'M52', [
                'home.personal.money.view' => [['আয়, খরচ ও কোথায় কত টাকা দেখা', 'View income, expenses and balances'], false],
                'home.personal.money.record' => [['আয়, খরচ ও টাকা সরানো লেখা', 'Record income, expenses and transfers'], false],
                'home.personal.money.manage' => [['লেখা বাতিল, টাকার জায়গা ও বাজেট ঠিক করা', 'Undo entries, set accounts and the budget'], false],
                'home.personal.saving.view' => [['সঞ্চয় ও লক্ষ্য দেখা', 'View savings and goals'], false],
                'home.personal.saving.manage' => [['সঞ্চয় ও লক্ষ্য লেখা, জমা ও ভাঙানো', 'Record savings and goals, pay in and cash in'], false],
                'home.personal.lending.view' => [['ধার দেওয়া-নেওয়া দেখা', 'View money lent and borrowed'], false],
                'home.personal.lending.manage' => [['ধার দেওয়া-নেওয়া লেখা, ফেরত ও মাফ', 'Record money lent and borrowed, returns and letting off'], false],
                'home.personal.report.view' => [['মাস ও বছরের রিপোর্ট দেখা', 'View reports of months and years'], false],
                'home.personal.tax.view' => [['আয়কর রিটার্নের তালিকা দেখা ও নামানো', 'View and download the lists for the tax return'], false],
                'home.personal.tax.manage' => [['আয়কর রিটার্নের তালিকা সাজানো', 'Arrange the lists for the tax return'], false],
                'home.personal.privacy.manage' => [['গোপনীয়তা: AI-কে হিসাব দেখতে দেওয়া বা বন্ধ', 'Privacy: let AI read the book or not'], true],
            ]],
            // Batch 32 (M53): a family. What a member sees and writes is set for each one (Family\Support\FamilyRights).
            'home.family' => [['পরিবার', 'Family'], 'M53', [
                'home.family.member.view' => [['পরিবারের সদস্য দেখা', 'View members of the family'], false],
                'home.family.member.manage' => [['সদস্য যোগ, কে কী দেখবে ও লিখবে ঠিক করা', 'Add members and set who sees and writes what'], true],
                'home.family.spend.view' => [['পরিবারের খরচের পাতা খোলা (যার যতটুকু)', 'Open the costs of the family (as far as the member may)'], false],
                'home.family.spend.record' => [['পরিবারের খরচ ও দেওয়া টাকা লেখা', 'Record costs of the family and money given'], false],
                'home.family.spend.manage' => [['যে কারো লেখা খরচ বদল ও বাতিল', 'Change and undo what anybody wrote'], false],
                // Batch 33 (M53.03 to M53.05).
                'home.family.year.view' => [['বছরের বাজেট দেখা', 'View the budget of the year'], false],
                'home.family.year.manage' => [['বছরের বাজেট ঠিক করা', 'Set the budget of the year'], false],
                'home.family.remit.view' => [['বিদেশ থেকে আসা টাকা ও তার খরচ দেখা', 'View money sent from abroad and how it is spent'], false],
                'home.family.remit.record' => [['বিদেশ থেকে আসা টাকা ও তার খরচ লেখা', 'Record money sent from abroad and how it is spent'], false],
                'home.family.remit.manage' => [['বিদেশ থেকে আসা টাকার লেখা বদল ও বাতিল', 'Change and undo money sent from abroad'], false],
                'home.family.summary.view' => [['মাস শেষের পরিবারের হিসাব দেখা (যার যতটুকু)', 'View the family summary of a month (as far as the member may)'], false],
            ]],
            // Batch 33 (M54): a mess. A member with a login holds only the two "own" keys (Mess\Support\MessRoles).
            'home.mess' => [['মেস', 'Mess'], 'M54', [
                'home.mess.own.view' => [['নিজের মিল ও নিজের হিসাব দেখা', 'View own meals and own account'], false],
                'home.mess.own.record' => [['নিজের মিল লেখা', 'Record own meals'], false],
                'home.mess.member.view' => [['সদস্য, রুম ও সিট দেখা', 'View members, rooms and seats'], false],
                'home.mess.member.manage' => [['সদস্য, রুম ও সিট লেখা ও বদল', 'Record and change members, rooms and seats'], false],
                'home.mess.meal.view' => [['সবার মিল ও বাজারের পালা দেখা', 'View meals of everybody and bazar turns'], false],
                'home.mess.meal.record' => [['সবার মিল ও বাজারের পালা লেখা', 'Record meals of everybody and bazar turns'], false],
                'home.mess.cost.view' => [['বাজার, অন্য খরচ ও কে কত জমা দিল দেখা', 'View bazar, other costs and who gave how much'], false],
                'home.mess.cost.record' => [['বাজার, অন্য খরচ ও সদস্যের জমা লেখা', 'Record bazar, other costs and money given by members'], false],
                'home.mess.cost.manage' => [['লেখা খরচ ও জমা বদল বা বাতিল', 'Change or undo costs and money given'], false],
                'home.mess.account.view' => [['মিল রেট ও সবার হিসাব দেখা', 'View the meal rate and the accounts of everybody'], false],
                'home.mess.account.manage' => [['খরচ ভাগের নিয়ম, মাস শেষ করা, টাকা ফেরত ও হিসাব পাঠানো', 'Set how costs are shared, close a month, pay back and send accounts'], false],
                'home.mess.manager.change' => [['ম্যানেজার বদল ও হিসাব বুঝিয়ে দেওয়া', 'Change the manager and hand over the accounts'], false],
                'home.mess.privacy.manage' => [['গোপনীয়তা: AI-কে হিসাব দেখতে দেওয়া বা বন্ধ', 'Privacy: let AI read the book or not'], true],
            ]],
            // Batch 33 (M55): a landlord. The papers of a tenant only when the owner gives that key.
            'home.rent' => [['বাড়িভাড়া', 'Rented houses'], 'M55', [
                'home.rent.unit.view' => [['বাড়ি, ফ্ল্যাট ও দোকান দেখা', 'View houses, flats and shops'], false],
                'home.rent.unit.manage' => [['বাড়ি, ফ্ল্যাট ও দোকান লেখা ও বদল', 'Record and change houses, flats and shops'], false],
                'home.rent.tenant.view' => [['ভাড়াটিয়ার নাম ও মোবাইল দেখা', 'View names and mobiles of tenants'], false],
                'home.rent.tenant.manage' => [['ভাড়াটিয়া লেখা, বদল ও চলে যাওয়া', 'Record and change tenants and their leaving'], false],
                'home.rent.tenant.papers' => [['ভাড়াটিয়ার NID ও ছবি দেখা ও রাখা', 'View and keep NID and picture of tenants'], false],
                // Batch 34 (M55.02 to M55.06).
                'home.rent.agreement.view' => [['ভাড়ার চুক্তি দেখা', 'View rent agreements'], false],
                'home.rent.agreement.manage' => [['ভাড়ার চুক্তি লেখা, বদল ও ভাড়া বাড়ানো', 'Record and change rent agreements and raise the rent'], false],
                'home.rent.bill.view' => [['ভাড়া ও বিল, কার কত বাকি দেখা', 'View rent, bills and who owes how much'], false],
                'home.rent.bill.record' => [['মাসের বিল তৈরি, মিটার লেখা ও টাকা নেওয়া', 'Make monthly bills, read meters and take money'], false],
                'home.rent.bill.manage' => [['বিল ও টাকা নেওয়া বদল, বাতিল ও মাফ', 'Change, undo or let off bills and money taken'], false],
                'home.rent.advance.view' => [['ভাড়াটিয়ার অগ্রিম দেখা', 'View advances of tenants'], false],
                'home.rent.advance.manage' => [['অগ্রিম নেওয়া, ফেরত ও সমন্বয়', 'Take, give back and set off advances'], false],
                'home.rent.repair.view' => [['মেরামত ও বাড়ির খরচ দেখা', 'View repairs and costs of houses'], false],
                'home.rent.repair.record' => [['মেরামত ও বাড়ির খরচ লেখা', 'Record repairs and costs of houses'], false],
                'home.rent.report.view' => [['বাড়ি ধরে লাভ-ক্ষতি দেখা', 'View profit and loss by house'], false],
                'home.rent.tax.view' => [['হোল্ডিং ট্যাক্স ও খাজনার তারিখ দেখা', 'View holding tax and land tax dates'], false],
                'home.rent.tax.manage' => [['হোল্ডিং ট্যাক্স ও খাজনা লেখা', 'Record holding tax and land tax'], false],
                'home.rent.privacy.manage' => [['গোপনীয়তা: AI-কে হিসাব দেখতে দেওয়া বা বন্ধ', 'Privacy: let AI read the book or not'], true],
            ]],
            // Batch 34 (M56): a personal assistant. All of it is one person's own; another role gets a key only when the owner gives it.
            'home.assistant' => [['ব্যক্তিগত সহকারী', 'Personal assistant'], 'M56', [
                'home.assistant.bill.view' => [['বিলের তারিখ দেখা', 'View bill dates'], false],
                'home.assistant.bill.manage' => [['বিলের তারিখ লেখা ও বিল দেওয়া', 'Record bill dates and pay bills'], false],
                'home.assistant.paper.view' => [['নিজের কাগজ ও মেয়াদ দেখা', 'View own papers and their last days'], false],
                'home.assistant.paper.manage' => [['নিজের কাগজ ও মেয়াদ রাখা', 'Keep own papers and their last days'], false],
                'home.assistant.task.view' => [['কাজের তালিকা দেখা', 'View the to-do list'], false],
                'home.assistant.task.manage' => [['কাজের তালিকা লেখা', 'Write the to-do list'], false],
                'home.assistant.day.view' => [['জন্মদিন ও বিশেষ দিন দেখা', 'View birthdays and special days'], false],
                'home.assistant.day.manage' => [['জন্মদিন ও বিশেষ দিন লেখা', 'Write birthdays and special days'], false],
                'home.assistant.voice.use' => [['বলে লেখা', 'Write by speaking'], false],
                'home.assistant.privacy.manage' => [['গোপনীয়তা: AI-কে হিসাব দেখতে দেওয়া বা বন্ধ', 'Privacy: let AI read the book or not'], true],
            ]],
            // Batch 25 (M27): advice on crops, first from the checked entries, then from a picture, then from an expert.
            'agri.advice' => [['ফসলের পরামর্শ', 'Advice on crops'], 'M27', [
                'agri.advice.knowledge.view' => [['রোগ ও পোকার যাচাই করা তথ্য দেখা', 'Read checked entries about diseases and pests'], false],
                'agri.advice.photo.create' => [['ফসলের ছবি দিয়ে প্রাথমিক ধারণা নেওয়া', 'Get a first idea from a picture of a crop'], false],
                'agri.advice.case.view' => [['বিশেষজ্ঞের কাছে পাঠানো প্রশ্ন ও উত্তর দেখা', 'View questions sent to an expert and the answers'], false],
                'agri.advice.case.create' => [['বিশেষজ্ঞের কাছে প্রশ্ন পাঠানো', 'Send a question to an expert'], false],
            ]],
            // Batch 25 (M28): the weather and what it means for the work of the days ahead.
            'agri.weather' => [['আবহাওয়া ও ফসলের সতর্কতা', 'Weather and crop alerts'], 'M28', [
                'agri.weather.forecast.view' => [['আবহাওয়ার পূর্বাভাস দেখা', 'View the forecast'], false],
                'agri.weather.alert.manage' => [['কোন সতর্কতা আসবে, SMS যাবে কি না ঠিক করা', 'Choose alerts and whether SMS go out'], false],
            ]],
            // Batch 25 (M29): prices in the markets around.
            'agri.market' => [['বাজার দর', 'Market prices'], 'M29', [
                'agri.market.price.view' => [['বাজার দর দেখা', 'View market prices'], false],
                'agri.market.price.create' => [['হাটের দাম জানানো', 'Report a price of a market'], false],
                'agri.market.watch.manage' => [['নিজের ফসল ও হাট বেছে রাখা, দামের খবর', 'Choose own crops and markets, and news of prices'], false],
            ]],
            // Batch 25 (M30): animals, poultry and ponds.
            // Batch 37: a rice mill and a cold storage (M61); goods, purchases and sales keep the common keys.
            'agri.rice_mill' => [['রাইস মিল ও হিমাগার', 'Rice mill and cold storage'], 'M61', [
                'agri.rice_mill.mill.view' => [['ধান কেনা, শুকানো ও ভাঙানোর হিসাব দেখা', 'View paddy bought, dried and milled'], false],
                'agri.rice_mill.mill.record' => [['ধান শুকানো ও ভাঙানো লেখা', 'Record drying and milling'], false],
                'agri.rice_mill.mill.manage' => [['ধান ভাঙানোর লেখা বাতিল, মিলের নিয়ম ঠিক করা', 'Take back milling records, set the mill'], false],
                'agri.rice_mill.storage.view' => [['হিমাগারের বস্তা, লট ও ঘর দেখা', 'View sacks, lots and rooms of the storage'], false],
                'agri.rice_mill.storage.record' => [['বস্তা রাখা ও ছাড়া লেখা', 'Record sacks coming in and going out'], false],
                'agri.rice_mill.storage.manage' => [['ঘর, মৌসুম ও ভাড়ার হার ঠিক করা, বস্তার লেখা বাতিল', 'Set rooms, seasons and rates, take back sack records'], false],
                'agri.rice_mill.rent.view' => [['বস্তার ভাড়া ও কার কত বাকি দেখা', 'View rent for sacks and who owes'], false],
                'agri.rice_mill.rent.manage' => [['ভাড়ার বিল করা ও বাতিল', 'Make and take back rent bills'], false],
                'agri.rice_mill.advance.view' => [['বস্তার বিপরীতে ঋণদাতার অগ্রিম দেখা', 'View advances of lenders against sacks'], false],
                'agri.rice_mill.advance.manage' => [['বস্তার বিপরীতে ঋণদাতার অগ্রিম লেখা', 'Record advances of lenders against sacks'], false],
                'agri.rice_mill.cost.view' => [['মিল ও হিমাগারের খরচ দেখা', 'View costs of the mill and the storage'], false],
                'agri.rice_mill.cost.record' => [['বিদ্যুৎ, শ্রমিক ও মেরামতের খরচ লেখা', 'Record costs of electricity, labour and repairs'], false],
            ]],
            // Batch 47: what only a fish farm or hatchery has (M85). Ponds, cycles, feed, medicine, deaths and sales keep the keys of agri.livestock.
            'agri.fishery' => [['মাছ চাষ ও হ্যাচারি', 'Fish farming and hatchery'], 'M85', [
                'agri.fishery.lease.view' => [['পুকুরের লিজ ও লিজের টাকা দেখা', 'View leases of ponds and their money'], false],
                'agri.fishery.lease.manage' => [['পুকুরের লিজ ও লিজের টাকা লেখা', 'Record leases of ponds and their money'], false],
                'agri.fishery.arot.view' => [['আড়তদারের হিসাব দেখা', 'View the accounts of arotdars'], false],
                'agri.fishery.arot.manage' => [['আড়তদার, কমিশন ও হিসাব মেলানো', 'Set arotdars and commission, settle accounts'], false],
                'agri.fishery.hatchery.view' => [['ব্রুড মাছ, রেণু ও পোনা দেখা', 'View brood fish, spawn and fry'], false],
                'agri.fishery.hatchery.record' => [['ব্রুড মাছ, রেণু ও পোনার কাজ লেখা', 'Record brood fish, spawn and fry'], false],
                'agri.fishery.hatchery.sell' => [['রেণু ও পোনা বিক্রি লেখা', 'Record sales of spawn and fry'], false],
                'agri.fishery.hatchery.manage' => [['হ্যাচারির বিক্রি ও ব্যাচ বাতিল', 'Take back sales and rounds of the hatchery'], false],
            ]],
            'agri.livestock' => [['পশু, মুরগি ও মাছ', 'Animals, poultry and fish'], 'M30', [
                'agri.livestock.unit.view' => [['পশু, পাল ও পুকুর দেখা', 'View animals, flocks and ponds'], false],
                'agri.livestock.unit.manage' => [['পশু, পাল, পুকুর ও ব্যাচ যোগ, বদল ও শেষ করা', 'Add, change and finish animals, flocks, ponds and batches'], false],
                'agri.livestock.record.create' => [['খাবার, চিকিৎসা, ওজন, মৃত্যু ও উৎপাদন লেখা', 'Record feed, treatment, weight, deaths and produce'], false],
                'agri.livestock.record.cancel' => [['খাবার, চিকিৎসা ও উৎপাদনের লেখা বাতিল', 'Cancel records of feed, treatment and produce'], false],
                'agri.livestock.money.create' => [['পশু ও মাছ কেনা-বেচা লেখা', 'Record buying and selling animals and fish'], false],
                'agri.livestock.money.reverse' => [['পশু ও মাছ কেনা-বেচা বাতিল', 'Reverse buying and selling of animals and fish'], false],
                'agri.livestock.profit.view' => [['পশু ও মাছের খরচ ও লাভ দেখা', 'View cost and profit of animals and fish'], false],
                // Batch 35 (M57, M58): these two farms use the keys above too.
                'agri.livestock.plan.view' => [['টিকা ও ওষুধের তালিকা দেখা', 'View plans of vaccines and medicine'], false],
                'agri.livestock.plan.manage' => [['টিকা ও ওষুধের তালিকা বানানো ও বদল', 'Make and change plans of vaccines and medicine'], false],
                'agri.livestock.dealer.view' => [['ফিড ডিলারের বাকি ও দাদন দেখা', 'View dues and dadon with feed dealers'], false],
                'agri.livestock.dealer.manage' => [['ফিড ডিলারের হিসাব লেখা ও মেলানো', 'Record and settle accounts with feed dealers'], false],
                // Batch 36 (M58.05): milk of a dairy farm to daily customers; who only delivers sees no price.
                'agri.livestock.milk.view' => [['দুধের গ্রাহক, দাম ও বিল দেখা', 'View milk customers, prices and bills'], false],
                'agri.livestock.milk.deliver' => [['রোজ কাকে কত দুধ দেওয়া হলো লেখা', 'Record the milk given to customers each day'], false],
                'agri.livestock.milk.manage' => [['দুধের গ্রাহক ও দাম ঠিক করা, মাসের বিল করা', 'Set milk customers and prices, make monthly bills'], false],
            ]],
            'agri.harvest' => [['ফসল তোলা', 'Harvest'], 'M08', [
                'agri.harvest.harvest.view' => [['ফসল তোলা দেখা', 'View harvests'], false],
                'agri.harvest.harvest.create' => [['ফসল তোলা লেখা', 'Enter harvests'], false],
                'agri.harvest.harvest.reverse' => [['ফসল তোলা ফেরত ও সংশোধন', 'Reverse and correct harvests'], false],
                'agri.harvest.lot.update' => [['ফসলের লটের মান ও আর্দ্রতা বদলানো', 'Change grade and moisture of harvest lots'], false],
                'agri.harvest.lot.split' => [['ফসলের লট ভাগ করা ও ভাগ বাতিল', 'Split harvest lots and reverse splits'], false],
                'agri.harvest.other_use.view' => [['ফসলের অন্য ব্যবহার দেখা', 'View other use of crop'], false],
                'agri.harvest.other_use.create' => [['ফসলের অন্য ব্যবহার লেখা', 'Enter other use of crop'], false],
                'agri.harvest.other_use.reverse' => [['ফসলের অন্য ব্যবহার ফেরত ও সংশোধন', 'Reverse and correct other use of crop'], false],
                'agri.harvest.other_use.export' => [['ফসলের অন্য ব্যবহার প্রিন্ট বা Excel', 'Export other use of crop'], false],
            ]],
        ];
    }

    /**
     * Starting keys of the template roles (§2.3 matrix): Manager does daily
     * work and sees money reports; Data entry records; Viewer only looks.
     *
     * @return array<string, list<string>>
     */
    public static function templates(): array
    {
        $all = array_keys(self::all());
        $notOwnerOnly = array_values(array_filter($all, fn ($k) => ! self::ownerOnly($k)));
        $views = array_values(array_filter($notOwnerOnly, fn ($k) => str_ends_with($k, '.view')));

        return [
            // Batch 18: a whole NID number only when the owner gives that right.
            // Batch 19: nor what anybody earns (M79.04 to M79.09).
            'manager' => array_values(array_diff($notOwnerOnly, ['core.document.identity.view', 'hr.employee.nid', 'hr.salary.view', 'hr.salary.manage', 'hr.salary.approve', 'hr.salary.pay',
                // Batch 26: nor tax and funds of employees, what somebody gets at the end, or the owner's zakat.
                'hr.fund.view', 'hr.fund.manage', 'hr.fund.pay', 'hr.leaving.view', 'hr.leaving.manage', 'hr.leaving.approve',
                'core.ledger.zakat.view', 'core.ledger.zakat.manage', 'core.ledger.zakat.pay',
                // Batch 21: closing a year and the whole papers of a driver, only when the owner gives it.
                'core.ledger.year.close', 'core.ledger.year.reopen', 'transport.vehicle.driver.kyc',
                // Batch 22: giving up what a driver owes, only when the owner gives it.
                'transport.collection.write_off.create',
                // Batch 30: the word of the committee for the public accounts, and approving a loan, only when the owner gives it.
                'community.mosque.public.approve', 'community.association.loan.approve',
                // Batch 31: sharing out the profit of a year.
                'community.association.profit.manage',
                // Batch 32: the tax papers of a person, only when the owner gives them.
                'home.personal.tax.view', 'home.personal.tax.manage',
                // Batch 33: NID and picture of a tenant.
                'home.rent.tenant.papers',
                // Batch 51: whole mobiles of visitors, only when the owner gives it.
                'community.building.visit.number',
                // Batch 34 (M56): somebody's own bills, papers, tasks and days.
                ...array_filter($all, fn (string $k) => str_starts_with($k, 'home.assistant.'))])),
            'data_entry' => [
                'core.business.profile.view', 'core.report.dashboard.view',
                'core.party.party.view', 'core.party.party.create',
                'core.sales.sale.view', 'core.sales.sale.create', 'core.sales.collection.create', 'core.sales.sale.export',
                'core.sales.collection.view', 'core.sales.collection.export', 'core.sales.sale_return.create', 'core.sales.memo.share',
                'core.purchase.purchase.view', 'core.purchase.purchase.create', 'core.purchase.supplier_payment.create', 'core.purchase.return.create',
                'core.inventory.online.view', 'core.inventory.item.view', 'core.inventory.item.create',
                'core.ledger.expense.view', 'core.ledger.expense.create',
                'core.ledger.income.view', 'core.ledger.income.create', 'core.ledger.transfer.view', 'core.ledger.transfer.create',
                'core.ledger.ledger.view', 'core.ledger.loan.view',
                'core.party.ledger.view',
                'core.ledger.bill.view', 'core.ledger.bill.pay', 'core.ledger.petty.view', 'core.ledger.petty.top_up',
                'core.ledger.staff.view', 'core.ledger.staff.advance', 'core.ledger.staff.settle',
                'core.ledger.meter.view', 'core.ledger.meter.reading', 'core.ledger.meter.recharge',
                'core.document.document.view', 'core.document.document.create',
                // Batch 18: prints stickers; what a page shows stays with the manager.
                'core.qr.code.view', 'core.qr.code.print',
                'core.inventory.stock.view',
                'core.asset.asset.view', 'core.asset.asset.create',
                'core.operation.reminder.view', 'core.operation.reminder.create', 'core.operation.reminder.update_own',
                'agri.farm.farm.view', 'agri.farm.plot.view', 'agri.farm.plot.create',
                'agri.crop_cycle.cycle.view', 'agri.crop_cycle.cycle.create', 'agri.crop_cycle.cycle.update_own',
                'agri.crop_cycle.activity.view', 'agri.crop_cycle.activity.create', 'agri.crop_cycle.activity.update_own',
                'agri.crop_cycle.schedule.view', 'agri.crop_cycle.schedule.create', 'agri.crop_cycle.schedule.update_own',
                'agri.labor.worker.view', 'agri.labor.worker.create', 'agri.labor.attendance.view', 'agri.labor.attendance.create',
                'agri.labor.attendance.update_own', 'agri.labor.wage.view', 'agri.labor.wage.pay', 'agri.labor.advance.create',
                'agri.labor.machine.view', 'agri.labor.machine.create', 'agri.labor.machine_use.view',
                'agri.labor.machine_use.create', 'agri.labor.machine_use.update_own',
                'agri.harvest.harvest.view', 'agri.harvest.harvest.create',
                'agri.harvest.other_use.view', 'agri.harvest.other_use.create',
                'core.inventory.lot.view',
                'ai.assistant.entry.create', 'ai.assistant.entry.view', 'ai.assistant.question.create', 'ai.assistant.usage.view',
                'core.sales.sale.confirm_ai', 'core.sales.collection.confirm_ai', 'core.purchase.purchase.confirm_ai',
                'core.purchase.supplier_payment.confirm_ai', 'core.ledger.expense.confirm_ai', 'core.ledger.income.confirm_ai',
                // Batch 9: price lists, quotations, challans, POS counter, cheques, VAT.
                'core.sales.price_list.view',
                'core.sales.quotation.view', 'core.sales.quotation.create', 'core.sales.quotation.send',
                'core.sales.challan.view', 'core.sales.challan.create', 'core.sales.challan.update',
                'commerce.pos.sale.create', 'commerce.pos.sale.view', 'commerce.pos.label.print', 'commerce.pos.outlet.view',
                'core.ledger.cheque.view', 'core.ledger.cheque.create',
                'core.ledger.bank_recon.view', 'core.ledger.bank_recon.create',
                'core.ledger.vat.view',
                // Batch 10: the cashier opens and closes the drawer; reopening and stock conflicts stay with the manager.
                'commerce.pos.shift.view', 'commerce.pos.shift.open', 'commerce.pos.shift.close',
                // Batch 12: puts products online and packs orders; refusing an order stays with the manager.
                'commerce.seller.listing.view', 'commerce.seller.listing.create', 'commerce.seller.listing.update',
                'commerce.seller.delivery.view', 'commerce.seller.order.view', 'commerce.seller.order.update',
                // Batch 16: drafts what a courier handed over; the manager writes it in the books.
                'commerce.seller.remit.view', 'commerce.seller.remit.create',
                // Batch 17: answers buyers; agreeing on another price stays with the manager.
                'commerce.seller.chat.view', 'commerce.seller.chat.reply', 'commerce.seller.offer.view',
                // Batch 21: writes deposits, services and instalments paid; targets, duty and terms stay with the manager.
                'core.ledger.instalment.view', 'core.ledger.instalment.pay', 'core.asset.service.view', 'core.asset.service.record', 'core.asset.holder.view',
                'transport.vehicle.vehicle.view', 'transport.vehicle.driver.view', 'transport.vehicle.duty.view',
                'transport.collection.deposit.view', 'transport.collection.deposit.create', 'transport.collection.target.view',
                // Batch 22: answers bookings; prices and areas stay with the manager.
                'commerce.service.profile.view', 'commerce.service.booking.view', 'commerce.service.booking.answer',
                // Batch 23: does the job and takes the money; letting off stays with the manager.
                'commerce.service.job.work', 'commerce.service.bill.take', 'core.qr.message.view',
                // Batch 24: hands vehicles over, takes the money, writes trips and repairs; reversing, deposits back and rates stay with the manager.
                'transport.vehicle.cost.view', 'transport.vehicle.cost.manage', 'transport.vehicle.incident.view', 'transport.vehicle.incident.manage',
                'transport.rental.booking.view', 'transport.rental.booking.manage', 'transport.rental.handover.manage', 'transport.rental.money.take',
                'transport.trip.trip.view', 'transport.trip.trip.manage', 'transport.trip.money.take',
                // Batch 25: writes the day's work on animals and fuel, reports prices, asks for advice; money of animals, undoing and rules stay with the manager.
                'transport.fleet.fuel.view', 'transport.fleet.fuel.create',
                'agri.advice.knowledge.view', 'agri.advice.photo.create', 'agri.advice.case.view', 'agri.advice.case.create',
                'agri.weather.forecast.view', 'agri.market.price.view', 'agri.market.price.create',
                'agri.livestock.unit.view', 'agri.livestock.record.create',
                'agri.livestock.plan.view', // batch 35
                'agri.livestock.milk.deliver', 'commerce.feed_shop.credit.view', // batch 36
                'agri.rice_mill.mill.view', 'agri.rice_mill.mill.record', 'agri.rice_mill.storage.view', 'agri.rice_mill.storage.record', // batch 37
                'commerce.tailoring.measure.view', 'commerce.tailoring.measure.manage', 'commerce.tailoring.order.view', 'commerce.tailoring.order.create', 'commerce.tailoring.work.manage',
                // Batch 38: the counter of a phone shop and of a building materials shop; wages, used phones, instalments, taking back and rules stay with the manager.
                'commerce.phone_shop.serial.manage', 'commerce.phone_shop.warranty.view', 'commerce.phone_shop.warranty.manage', 'commerce.phone_shop.repair.view', 'commerce.phone_shop.repair.create', 'commerce.phone_shop.repair.work',
                'commerce.hardware.site.view', 'commerce.hardware.delivery.view', 'commerce.hardware.delivery.manage',
                // Batch 39: the counter of an agent and of a book shop; limits, taking back, commission and company prices stay with the manager.
                'commerce.mfs_agent.float.view', 'commerce.mfs_agent.entry.create', 'commerce.mfs_agent.day.close', 'commerce.book_shop.school.view', 'commerce.book_shop.school.manage',
                // Batch 40: the day's work of a bakery and of a caterer; recipes, prices, wages, bills, calling off and taking back stay with the manager.
                'commerce.book_shop.season.view', 'commerce.bakery.batch.view', 'commerce.bakery.batch.record', 'commerce.bakery.order.view', 'commerce.bakery.order.manage', 'commerce.bakery.supply.view', 'commerce.bakery.supply.record',
                'service.events.booking.view', 'service.events.booking.manage', 'service.events.money.view', 'service.events.money.take', 'service.events.package.view', 'service.events.cost.record',
                // Batch 41: the store of a decorator, the front desk of a hotel, the floor of a factory; prices, identity papers, calling off, commission, lists of materials, profit and taking back stay with the manager.
                'service.events.gear.view', 'service.events.hire.view', 'service.events.hire.record',
                'service.hotel.room.view', 'service.hotel.room.clean', 'service.hotel.booking.view', 'service.hotel.booking.manage', 'service.hotel.guest.view', 'service.hotel.guest.manage', 'service.hotel.bill.view', 'service.hotel.bill.record',
                'commerce.factory.order.view', 'commerce.factory.order.record',
                // Batch 42: the floor of a workshop and of a kiln; prices, bills, wages, costs, money given ahead and taking back stay with the manager.
                'commerce.furniture.order.view', 'commerce.furniture.order.manage', 'commerce.furniture.make.view', 'commerce.furniture.make.record', 'commerce.brick.season.view', 'commerce.brick.season.record',
                // Batch 47: the front desk and the workshop of a garage, the ponds and tanks of a fish farm; calling off, commission, wages, SMS, leases, arotdars, profit and taking back stay with the manager.
                'service.garage.vehicle.view', 'service.garage.vehicle.manage', 'service.garage.job.view', 'service.garage.job.record', 'service.garage.work.record', 'service.garage.bill.record', 'service.garage.reminder.view',
                'agri.fishery.hatchery.view', 'agri.fishery.hatchery.record',
                // Batch 46: the floor, the kitchen and the counter of a restaurant, the shelves of a pharmacy; recipes, prices, calling off, VAT and service charge, companies, profit stay with the manager.
                'service.restaurant.menu.view', 'service.restaurant.order.view', 'service.restaurant.order.record', 'service.restaurant.kitchen.record', 'service.restaurant.bill.record', 'service.restaurant.market.view', 'service.restaurant.market.record',
                'commerce.pharmacy.return.view', 'commerce.pharmacy.return.record',
                // Batch 45: the desk of a diagnostic centre and the day's work of a vet clinic; prices, larger discounts, taking back, referring doctors, SMS rules, income and costs stay with the manager.
                'health.diagnostic.test.view', 'health.diagnostic.bill.view', 'health.diagnostic.bill.record', 'health.diagnostic.patient.view', 'health.diagnostic.patient.manage', 'health.diagnostic.ready.record', 'health.diagnostic.message.send', 'health.diagnostic.reagent.view', 'health.diagnostic.reagent.record',
                'health.vet.animal.view', 'health.vet.animal.manage', 'health.vet.visit.view', 'health.vet.visit.record', 'health.vet.vaccine.view', 'health.vet.vaccine.record',
                // Batch 44: attendance of a coaching centre, the book and the fees of a tutor, the desk of a chamber; rates, discounts, taking back, pay, costs and profit stay with the manager.
                'education.coaching.presence.view', 'education.coaching.presence.record', 'education.tutor.student.view', 'education.tutor.student.manage', 'education.tutor.lesson.view', 'education.tutor.lesson.record', 'education.tutor.fee.view', 'education.tutor.fee.take',
                'health.chamber.serial.view', 'health.chamber.serial.record', 'health.chamber.patient.view', 'health.chamber.patient.manage', 'health.chamber.message.send', 'health.chamber.fee.view', 'health.chamber.fee.take',
                // Batch 43: the office of a school and of a coaching centre, the yard of a kiln; fees and discounts, taking back, pay, funds, costs and reports stay with the manager.
                'commerce.brick.stock.view', 'commerce.brick.stock.record', 'education.school.student.view', 'education.school.student.manage', 'education.school.fee.view', 'education.school.fee.take', 'education.school.gift.view', 'education.school.gift.record',
                'education.coaching.batch.view', 'education.coaching.student.view', 'education.coaching.student.manage', 'education.coaching.fee.view', 'education.coaching.fee.take',
                // Batch 26: the day's work of a bus, a charging garage and a salon; closing, shares, rates, commission and undoing stay with the manager.
                'transport.city_bus.sheet.view', 'transport.city_bus.sheet.create', 'transport.charging.log.view', 'transport.charging.log.create',
                'service.salon.service.view', 'service.salon.appointment.view', 'service.salon.appointment.manage', 'service.salon.bill.view', 'service.salon.bill.create',
                'service.salon.package.view', 'service.salon.package.sell', 'service.salon.supply.view', 'service.salon.supply.create', 'service.salon.customer.view', 'service.salon.customer.manage',
                // Batch 27: the day's work of a laundry and a travel agency; prices, claims, whole passport numbers, buying prices, refunds and undoing stay with the manager.
                'service.laundry.price.view', 'service.laundry.order.view', 'service.laundry.order.create', 'service.laundry.work.manage', 'service.laundry.trip.view', 'service.laundry.trip.manage', 'service.laundry.bill.view', 'service.laundry.bill.create', 'service.laundry.claim.view',
                'service.travel.package.view', 'service.travel.traveller.view', 'service.travel.traveller.manage', 'service.travel.booking.view', 'service.travel.booking.manage', 'service.travel.money.receive', 'service.travel.ticket.view', 'service.travel.ticket.create',
                // Batch 28: the day's work on a site and at a press; bills, wages paid, taking back, costs of packages and profit stay with the manager.
                'service.contractor.project.view', 'service.contractor.cost.view', 'service.contractor.cost.create', 'service.contractor.material.view', 'service.contractor.material.record', 'service.contractor.labour.view', 'service.contractor.labour.record',
                'service.press.job.view', 'service.press.job.create', 'service.press.estimate.view', 'service.press.estimate.create',
                // Batch 29: the workshop of a press, own hours of a freelance team, lists of a mosque; prices, bills, wallets, pay, taking back and profit stay with the manager.
                'service.press.step.manage', 'service.press.proof.manage', 'service.press.delivery.create', 'service.press.stock.view', 'service.press.stock.record', 'service.press.outside.view', 'service.press.outside.create',
                'service.freelance.project.view', 'service.freelance.time.record', 'service.freelance.renewal.view',
                'community.mosque.committee.view', 'community.mosque.member.view', 'community.mosque.member.manage', 'community.mosque.donor.view', 'community.mosque.donor.manage',
                // Batch 30: the box, receipts and bills of a mosque, collecting at an association; pay, funds, publishing, loans and undoing stay with the manager.
                'community.mosque.donation.view', 'community.mosque.donation.record', 'community.mosque.cost.view', 'community.mosque.cost.record', 'community.mosque.fund.view', 'community.mosque.asset.view',
                'community.association.member.view', 'community.association.member.manage', 'community.association.share.record', 'community.association.saving.view', 'community.association.saving.record', 'community.association.passbook.view',
                // Batch 31: the counter of a building and of a club; rates, funds, sharing profit, terms of grants and undoing stay with the manager.
                'community.mosque.meeting.view', 'community.association.committee.view', 'community.association.meeting.view',
                'community.building.flat.view', 'community.building.flat.manage', 'community.building.charge.view', 'community.building.charge.record', 'community.building.cost.view', 'community.building.cost.record', 'community.building.fund.view', 'community.building.notice.view', 'community.building.committee.view', 'community.building.meeting.view',
                'community.club.member.view', 'community.club.member.manage', 'community.club.donor.view', 'community.club.donor.manage', 'community.club.gift.view', 'community.club.gift.record', 'community.club.program.view', 'community.club.program.record', 'community.club.committee.view', 'community.club.meeting.view',
                // Batch 32: the funds of a club; its annual report stays with the manager. A home gets its own roles (M53.01).
                'community.club.fund.view',
                // Batch 18: sees the offers and coupons; making them stays with the manager.
                'commerce.seller.promotion.view',
            ],
            'viewer' => array_values(array_diff($views, ['core.document.identity.view', 'service.garage.wage.view', 'service.garage.report.view', 'agri.fishery.lease.view', 'agri.fishery.arot.view', 'service.restaurant.recipe.view', 'service.restaurant.report.view', 'commerce.pharmacy.company.view', 'commerce.pharmacy.report.view', 'health.diagnostic.bill.view', 'health.diagnostic.patient.view', 'health.diagnostic.referrer.view', 'health.diagnostic.income.view', 'health.vet.report.view', 'education.coaching.presence.view', 'education.coaching.pay.view', 'education.coaching.cost.view', 'education.coaching.profit.view', 'education.tutor.student.view', 'education.tutor.lesson.view', 'education.tutor.fee.view', 'education.tutor.report.view', 'health.chamber.serial.view', 'health.chamber.patient.view', 'health.chamber.fee.view', 'health.chamber.income.view', 'health.chamber.pay.view', 'education.school.student.view', 'education.school.fee.view', 'education.school.pay.view', 'education.school.gift.view', 'education.school.cost.view', 'education.school.fund.view', 'education.school.report.view', 'education.coaching.student.view', 'education.coaching.fee.view', 'education.coaching.report.view', 'commerce.factory.wage.view', 'commerce.factory.cost.view', 'commerce.factory.buyer.view', 'commerce.furniture.money.view', 'commerce.furniture.cost.view', 'commerce.furniture.wage.view', 'commerce.furniture.plan.view', 'commerce.brick.cost.view', 'commerce.brick.wage.view', 'commerce.brick.dadon.view', 'service.events.hire.view', 'service.events.profit.view', 'service.hotel.guest.view', 'service.hotel.bill.view', 'service.hotel.agent.view', 'service.hotel.report.view', 'commerce.factory.bom.view', 'commerce.book_shop.season.view', 'commerce.bakery.recipe.view', 'commerce.bakery.supply.view', 'commerce.bakery.wage.view', 'service.events.money.view', 'service.events.cost.view', 'commerce.mfs_agent.float.view', 'commerce.mfs_agent.commission.view', 'commerce.book_shop.school.view', 'commerce.tailoring.wage.view', 'commerce.phone_shop.used.view', 'commerce.phone_shop.used_paper.view', 'commerce.phone_shop.plan.view', 'commerce.hardware.site.view', 'commerce.hardware.delivery.view', 'commerce.tailoring.measure.view', 'agri.rice_mill.rent.view', 'agri.rice_mill.advance.view', 'agri.rice_mill.cost.view', 'commerce.feed_shop.credit.view', 'commerce.feed_shop.company.view', 'agri.livestock.milk.view', 'agri.livestock.dealer.view', 'home.mess.own.view', 'home.mess.cost.view', 'home.mess.account.view', 'home.rent.tenant.view', 'home.rent.agreement.view', 'home.rent.bill.view', 'home.rent.advance.view', 'home.rent.report.view', 'home.rent.tax.view', 'home.assistant.bill.view', 'home.assistant.paper.view', 'home.assistant.task.view', 'home.assistant.day.view', 'home.family.remit.view', 'home.personal.tax.view', 'hr.employee.view', 'hr.attendance.view', 'hr.salary.view', 'hr.fund.view', 'hr.leaving.view', 'hr.leave.view', 'core.ledger.zakat.view', 'service.salon.commission.view', 'service.travel.traveller.view', 'service.travel.cost.view', 'service.contractor.profit.view', 'service.freelance.wallet.view', 'service.freelance.team.view', 'service.freelance.profit.view', 'community.mosque.member.view', 'community.mosque.donor.view', 'community.mosque.donation.view', 'community.mosque.pay.view', 'community.association.member.view', 'community.association.saving.view', 'community.association.loan.view', 'community.association.passbook.view', 'community.association.profit.view', 'community.building.visit.view', 'community.building.flat.view', 'community.building.charge.view', 'community.club.member.view', 'community.club.donor.view', 'community.club.gift.view', 'core.business.member.view', 'core.business.role.view', 'core.business.audit_log.view', 'ai.assistant.entry.view', 'ai.assistant.usage.view', 'core.registry.module.view'])),
        ];
    }

    /** Names of the template roles: key => [bn, en]. */
    public static function templateNames(): array
    {
        return [
            'owner' => ['মালিক', 'Owner'],
            'manager' => ['ম্যানেজার', 'Manager'],
            'data_entry' => ['ডাটা এন্ট্রি', 'Data entry'],
            'viewer' => ['দর্শক', 'Viewer'],
        ];
    }

    /**
     * The groups for the role editor, in the page language: module key =>
     * [label, permissions => [key => [label, owner_only]]].
     *
     * @return array<string, array{label: string, permissions: array<string, array{label: string, owner_only: bool}>}>
     */
    public static function catalogue(?string $locale = null): array
    {
        $i = ($locale ?? app()->getLocale()) === 'en' ? 1 : 0;
        $groups = [];

        foreach (self::rows() as $module => [$label, , $keys]) {
            $groups[$module] = [
                'label' => $label[$i],
                'permissions' => array_map(fn (array $p) => ['label' => $p[0][$i], 'owner_only' => $p[1]], $keys),
            ];
        }

        return $groups;
    }

    /** @return array<string, array{0: array{0: string, 1: string}, 1: bool}> every key with its label and owner-only mark */
    public static function all(): array
    {
        return array_merge(...array_map(fn (array $row) => $row[2], array_values(self::rows())));
    }

    public static function exists(string $key): bool
    {
        return array_key_exists($key, self::all());
    }

    public static function ownerOnly(string $key): bool
    {
        return (bool) (self::all()[$key][1] ?? false);
    }

    /** Keys any role other than Owner may hold. */
    public static function assignable(): array
    {
        return array_values(array_filter(array_keys(self::all()), fn ($k) => ! self::ownerOnly($k)));
    }
}
