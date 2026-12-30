<?php

namespace App\Support\Site;

/**
 * Detail pages for the 46 business types on the website. Modules and menus
 * follow Plan/06 §2 (presets) and §3 (menu labels); the daily steps are plain
 * examples of how the owner works. Each guide has: group, intro, menus of the
 * type's own module, the daily steps, and the modules turned on at signup and
 * those the owner can add later. Text is bilingual: [bn, en].
 *
 * What the code says. Pages ask BusinessTypeCatalog::guide(), which lays the
 * admin's name, icon, group, menus and modules over it (batch 49).
 */
class BusinessGuide
{
    /** Groups for the filter on the business types page. */
    public static function groups(): array
    {
        return [
            'shop' => ['bn' => 'দোকান ও বেচা-কেনা', 'en' => 'Shops and trade', 'icon' => '🏪'],
            'farm' => ['bn' => 'কৃষি ও খামার', 'en' => 'Farming', 'icon' => '🌾'],
            'service' => ['bn' => 'সেবা ব্যবসা', 'en' => 'Services', 'icon' => '🛎️'],
            'make' => ['bn' => 'কারখানা ও উৎপাদন', 'en' => 'Making and factories', 'icon' => '🏭'],
            'transport' => ['bn' => 'পরিবহন', 'en' => 'Transport', 'icon' => '🛺'],
            'edu_health' => ['bn' => 'শিক্ষা ও চিকিৎসা', 'en' => 'Education and health', 'icon' => '🏫'],
            'community' => ['bn' => 'সমিতি ও প্রতিষ্ঠান', 'en' => 'Associations and institutions', 'icon' => '🤝'],
            'personal' => ['bn' => 'ব্যক্তিগত ও পরিবার', 'en' => 'Personal and family', 'icon' => '👤'],
        ];
    }

    /** Module names used on the pages (always-on modules are listed separately). */
    public static function modules(): array
    {
        return [
            'M05' => ['জমি ও খামার', 'Farm and land'], 'M06' => ['ফসলের মৌসুম ও কাজ', 'Crop seasons and work'],
            'M07' => ['মজুর ও যন্ত্র', 'Labour and machinery'], 'M08' => ['ফসল তোলা', 'Harvest'],
            'M09' => ['স্টক', 'Stock'], 'M11' => ['কেনা ও সাপ্লায়ার', 'Purchases and suppliers'],
            'M12' => ['বিক্রি ও ইনভয়েস', 'Sales and invoices'], 'M14' => ['দোকান / POS', 'Shop counter (POS)'],
            'M15' => ['অনলাইনে বিক্রি (Seller Center)', 'Sell online (Seller Center)'], 'M16' => ['অনলাইন দোকান', 'Online storefront'],
            'M17' => ['কার্ট ও অর্ডার', 'Cart and orders'], 'M18' => ['পেমেন্ট', 'Payments'], 'M19' => ['ডেলিভারি', 'Delivery'],
            'M21' => ['অফার ও প্রমোশন', 'Offers and promotion'], 'M27' => ['কৃষি পরামর্শ', 'Farm advice'],
            'M28' => ['আবহাওয়ার সতর্কতা (আবহাওয়ার সেবা চালু থাকলে)', 'Weather alerts (where the weather service is on)'], 'M29' => ['বাজার দর', 'Market prices'],
            'M30' => ['গবাদি পশু ও মাছ', 'Livestock and fish'], 'M33' => ['সম্পদের তালিকা', 'Asset register'],
            'M34' => ['কাগজপত্র ও মেয়াদ', 'Documents and expiry'], 'M35' => ['QR ও পাবলিক পাতা', 'QR and public page'],
            'M36' => ['AI সহকারী (AI চালু থাকলে)', 'AI assistant (where AI is on)'], 'M37' => ['গাড়ি ও চালক', 'Vehicles and drivers'],
            'M38' => ['দৈনিক জমা ও আদায়', 'Daily deposit and collection'], 'M39' => ['ভাড়া ও ট্রিপ', 'Rentals and trips'],
            'M40' => ['ফ্লিটের হিসাব', 'Fleet add-on'], 'M41' => ['কাজ ও সময়সূচি', 'Work and schedule'],
            'M52' => ['ব্যক্তিগত হিসাব', 'Personal finance'], 'M79' => ['HR ও বেতন', 'HR and payroll'],
            'M81' => ['সেবা বুকিং', 'Service booking'],
        ];
    }

    /** Services every business has (Plan/06 §1). */
    public static function core(): array
    {
        return [
            ['🧾', 'হিসাব-খাতা, ক্যাশ ও ব্যাংক', 'Accounts, cash and bank'],
            ['👥', 'পার্টি ও বাকি খাতা', 'Parties and dues'],
            ['📊', 'রিপোর্ট ও ড্যাশবোর্ড', 'Reports and dashboard'],
            ['📲', 'SMS ও নোটিফিকেশন', 'SMS and alerts'],
            ['🔐', 'কর্মী, অনুমতি ও নিরাপত্তা', 'Staff, permissions and security'],
            ['📶', 'মোবাইল আর কম্পিউটারের ব্রাউজারে চলে', 'Works in the browser of a phone or computer'],
        ];
    }

    /**
     * code => [group, own module, [intro bn, en], [menus bn, en], [steps bn, en], signup, optional]
     * Menus and steps are separated by "|".
     */
    private static function rows(): array
    {
        return [
            'farm' => ['farm', 'M05–M08', ['জমি, ফসলের মৌসুম, মজুর আর ফসল তোলার হিসাব রাখুন। প্রতিটা ফসলে কত খরচ আর কত লাভ, নিজে থেকে হিসাব হয়।', 'Keep land, crop seasons, workers and harvest in one place. Cost and profit for each crop are worked out for you.'],
                ['জমি ও প্লট|ফসলের মৌসুম|চাষের কাজ ও উপকরণ|মজুর ও মজুরি|যন্ত্র ভাড়া|ফসল তোলা ও লাভ', 'Farms and plots|Crop seasons|Field work and inputs|Workers and wages|Machine hire|Harvest and crop profit'],
                ['জমি আর প্লট যোগ করুন, কোন জমিতে কোন ফসল তা ঠিক করুন|বীজ, সার, সেচ আর মজুরির খরচ দিনে দিনে লিখুন|ফসল তুলে কত মণ হলো আর কত দামে বেচলেন লিখুন|প্রতি ফসল আর প্রতি প্লটের লাভ-ক্ষতি দেখুন', 'Add your land and plots and choose the crop for each|Write seed, fertiliser, irrigation and wage costs day by day|Record the harvest weight and the price you sold at|See profit or loss for each crop and plot'],
                'M09 M11 M12 M33 M41', 'M14 M15 M27 M28 M29 M30 M34 M36 M79'],
            'retail' => ['shop', null, ['মুদি, কসমেটিক্স বা যেকোনো খুচরা দোকানের বেচা-কেনা, স্টক আর বাকি এক জায়গায়। কাউন্টারে POS দিয়ে দ্রুত বিক্রি।', 'Sales, stock and dues for any retail shop. Sell fast at the counter with the POS.'],
                ['POS কাউন্টার|পণ্য ও স্টক|কেনা ও সাপ্লায়ার|বিক্রি ও ইনভয়েস|বাকি খাতা|দিন শেষের হিসাব', 'POS counter|Products and stock|Purchases and suppliers|Sales and invoices|Dues|Shift close'],
                ['পণ্য আর শুরুর স্টক যোগ করুন, চাইলে Excel থেকে|কাউন্টারে বারকোড বা নাম দিয়ে বিক্রি করুন, রসিদ দিন|সাপ্লায়ারের কাছ থেকে মাল কিনলে স্টক নিজে বাড়ে|দিন শেষে ক্যাশ মিলিয়ে বিক্রি আর লাভ দেখুন', 'Add products and opening stock, from Excel if you like|Sell at the counter by barcode or name and print a receipt|Stock goes up by itself when you buy from a supplier|Close the day, match the cash and see sales and profit'],
                'M09 M11 M12 M14', 'M15 M16 M17 M18 M19 M21 M33 M34 M36 M79'],
            'supplier' => ['shop', null, ['পাইকারি বা সাপ্লাই ব্যবসার কেনা, বেচা, চালান আর দোকানদারদের বাকি একসাথে। কে কত টাকা দেবে, এক নজরে।', 'Purchases, sales, delivery challans and shopkeepers\' dues for wholesale and supply. See who owes what at a glance.'],
                ['কেনা ও সাপ্লায়ার|কোটেশন ও অর্ডার|ইনভয়েস ও চালান|মূল্য তালিকা|বাকি আদায়|স্টক', 'Purchases and suppliers|Quotations and orders|Invoices and challans|Price lists|Collections|Stock'],
                ['কোম্পানি বা আড়ত থেকে কেনা মাল লিখুন|দোকানদারকে কোটেশন দিন, অর্ডার হলে ইনভয়েস আর চালান|বাকিতে দিলে চাইলে SMS-এ হিসাব পাঠান, আদায় হলে লিখুন|কোন পার্টির কত বাকি আর কোন পণ্যে কত লাভ দেখুন', 'Record goods bought from companies or wholesalers|Send a quotation; when it is ordered, make the invoice and challan|Send an SMS statement for credit sales if you like; record each collection|See dues by party and profit by product'],
                'M09 M11 M12', 'M14 M15 M16 M17 M18 M19 M34 M36 M79'],
            'transport' => ['transport', 'M37–M38', ['সিএনজি, অটো, ট্রাক বা বাসের মালিকদের জন্য। প্রতিটা গাড়ির দৈনিক জমা, চালকের বকেয়া আর খরচ আলাদা করে দেখুন।', 'For owners of CNGs, autos, trucks and buses. See each vehicle\'s daily deposit, driver arrears and costs.'],
                ['গাড়ি|চালক|গাড়ির কাগজপত্র|দৈনিক জমা|বকেয়া|চালকের হিসাব মেটানো', 'Vehicles|Drivers|Vehicle documents|Daily deposit|Arrears|Driver settlement'],
                ['গাড়ি আর চালক যোগ করুন, কে কোন গাড়ি চালাবে ঠিক করুন|প্রতিদিনের জমা লিখুন, কম দিলে বকেয়া নিজে জমে|তেল, মেরামত আর যন্ত্রাংশের খরচ গাড়ি ধরে লিখুন|কাগজের মেয়াদ শেষের আগে সতর্কতা পান, গাড়ি ধরে লাভ দেখুন', 'Add vehicles and drivers and assign them|Record each day\'s deposit; a short payment becomes arrears by itself|Write fuel, repair and parts costs per vehicle|Get alerts before papers expire and see profit per vehicle'],
                'M33 M34 M41', 'M09 M36 M39 M40 M79'],
            'salon' => ['service', 'M42', ['সেলুন আর পার্লারের সেবা, অ্যাপয়েন্টমেন্ট, কর্মীর কমিশন আর কসমেটিক্সের স্টক।', 'Services, appointments, staff commission and cosmetics stock for salons and parlours.'],
                ['সেবার তালিকা|অ্যাপয়েন্টমেন্ট|সেবার বিল|কর্মীর কমিশন|কসমেটিক্স স্টক|গ্রাহকের ইতিহাস', 'Services|Appointments|Service billing|Staff commission|Cosmetics stock|Customer history'],
                ['সেবা আর দাম যোগ করুন, যেমন চুল কাটা, ফেসিয়াল|গ্রাহকের সময় বুক করুন, SMS চালু করলে মনে করিয়ে দেওয়া হয়|সেবা শেষে বিল করুন, কোন কর্মী করেছে লিখুন|মাস শেষে কর্মীর কমিশন আর লাভ দেখুন', 'Add services and prices, such as haircut or facial|Book customers in; switch SMS on and they get a reminder|Make the bill after the service and note the staff member|See staff commission and profit at month end'],
                'M09 M12 M14 M41', 'M33 M36 M79'],
            'laundry' => ['service', 'M43', ['কাপড় নেওয়া থেকে ধোয়া, ইস্ত্রি আর ফেরত দেওয়া পর্যন্ত প্রতিটা অর্ডারের খোঁজ।', 'Track each order from pickup through washing, ironing and delivery.'],
                ['পিকআপ অর্ডার|কাপড়ের হিসাব|কাজের ধাপ|ডেলিভারি|বিল', 'Pickup orders|Item tracking|Processing|Delivery|Billing'],
                ['গ্রাহকের কাপড় গুনে অর্ডার খুলুন, ট্যাগ নম্বর দিন|ধোয়া, শুকানো, ইস্ত্রির ধাপে অর্ডার এগিয়ে নিন|তৈরি হলে গ্রাহককে SMS দিন, ডেলিভারি লিখুন|বিল, বাকি আর দিনের আয় দেখুন', 'Count the customer\'s items, open an order and tag it|Move the order through washing, drying and ironing|Send an SMS when ready and record the delivery|See bills, dues and the day\'s income'],
                'M09 M12 M14 M41', 'M36 M79'],
            'travel' => ['service', 'M44', ['ট্রাভেল এজেন্সি, হজ্জ আর ওমরাহ প্যাকেজের বুকিং, যাত্রীর কাগজ আর কিস্তির হিসাব।', 'Bookings, passenger papers and instalments for travel agencies and Hajj and Umrah packages.'],
                ['প্যাকেজ|বুকিং|যাত্রীর কাগজপত্র|কিস্তি|এয়ার টিকিট|প্যাকেজের লাভ', 'Packages|Bookings|Passenger documents|Instalments|Air tickets|Package profit'],
                ['প্যাকেজ আর দাম তৈরি করুন|যাত্রী বুক করুন, পাসপোর্ট আর ভিসার মেয়াদ রাখুন|কিস্তির টাকা নিন, কার বাকি দেখুন, SMS চালু করলে মনে করিয়ে দেওয়া হয়|প্রতিটা প্যাকেজের খরচ আর লাভ দেখুন', 'Create packages and prices|Book passengers and keep passport and visa expiry dates|Take instalments and see who owes; switch SMS on to remind them|See cost and profit per package'],
                'M34 M41', 'M36 M79'],
            'construction' => ['service', 'M45', ['প্রতিটা প্রকল্পের মালামাল, মজুরি, অগ্রগতি আর বিলের হিসাব আলাদা করে।', 'Materials, labour, progress and bills kept separately for each project.'],
                ['প্রকল্প|মালামালের ব্যবহার|শ্রমিকের হাজিরা|কাজের অগ্রগতি|ঠিকাদারের বিল', 'Projects|Material usage|Labour attendance|Work progress|Contractor bills'],
                ['প্রকল্প খুলুন, বাজেট আর মালিকের তথ্য দিন|রড, সিমেন্ট, ইট কোন প্রকল্পে গেল লিখুন|শ্রমিকের হাজিরা আর মজুরি দিন|বিল দিন, আদায় লিখুন, প্রকল্প ধরে লাভ দেখুন', 'Open a project with its budget and client|Record which project the rod, cement and bricks went to|Take labour attendance and pay wages|Raise bills, record payments and see profit per project'],
                'M09 M11 M33 M41', 'M34 M36 M79'],
            'printing' => ['make', 'M46', ['কোটেশন থেকে কাজের অর্ডার, ছাপার ধাপ আর ডেলিভারি পর্যন্ত।', 'From quotation to job order, print stages and delivery.'],
                ['প্রিন্ট কোটেশন|কাজের অর্ডার|ছাপার ধাপ|কাগজ ও কালি স্টক|ডেলিভারি', 'Print quotations|Job orders|Production stages|Paper and ink stock|Delivery'],
                ['গ্রাহককে কোটেশন দিন, রাজি হলে কাজের অর্ডার|ডিজাইন, প্লেট, ছাপা, বাঁধাই ধাপে কাজ এগিয়ে নিন|কাগজ আর কালি কতটা লাগল তা স্টক থেকে কাটুন|ডেলিভারি দিয়ে বিল আর লাভ দেখুন', 'Send a quotation; when agreed, open a job order|Move the job through design, plate, print and binding|Take paper and ink used out of stock|Deliver, bill and see profit'],
                'M09 M11 M12 M41', 'M14 M36 M79'],
            'freelancer' => ['service', 'M47', ['ক্লায়েন্ট, প্রকল্প, ইনভয়েস, মার্কেটপ্লেসের ফি আর ডোমেইন-হোস্টিং রিনিউয়ের হিসাব।', 'Clients, projects, invoices, marketplace fees and domain and hosting renewals.'],
                ['ক্লায়েন্ট|প্রকল্প|ইনভয়েস|মার্কেটপ্লেসের ফি|টিমের পেমেন্ট|ডোমেইন ও হোস্টিং রিনিউ', 'Clients|Projects|Invoices|Marketplace fees|Team payments|Domain and hosting renewals'],
                ['ক্লায়েন্ট আর প্রকল্প যোগ করুন|কাজ শেষে ইনভয়েস দিন, ডলার আয় টাকায় লিখুন|টিমের কাজের টাকা আর ফি লিখুন|রিনিউয়ের আগে সতর্কতা পান, প্রকল্প ধরে লাভ দেখুন', 'Add clients and projects|Invoice when work is done and record dollar income in taka|Record team payments and fees|Get alerts before renewals and see profit per project'],
                'M34 M41', 'M36 M79'],
            'garage' => ['service', 'M84', ['মোটরসাইকেল, সিএনজি, গাড়ি আর ট্রাকের গ্যারেজ। গ্রাহকের গাড়ির আগের সব কাজ, জব কার্ড, পার্টস আর মজুরির বিল আর মেকানিকের কাজ এক জায়গায়।', 'For motorcycle, CNG, car and truck garages. Each customer vehicle\'s past work, job cards, parts and labour bills and mechanics\' work in one place.'],
                ['গ্রাহকের গাড়ি|জব কার্ড|পার্টস ও মজুরির বিল|মেকানিক|পরের সার্ভিসের রিমাইন্ডার', 'Customer vehicles|Job cards|Parts and labour bill|Mechanics|Service reminders'],
                ['গাড়ির নম্বর দিয়ে খুঁজুন, আগের কাজ দেখুন|সমস্যা আর আনুমানিক খরচ লিখে জব কার্ড খুলুন|কাজে লাগা পার্টস আর মজুরি দিয়ে বিল দিন|পরের সার্ভিসের দিন লিখে রাখুন, SMS চালু করলে গ্রাহক আগে খবর পান', 'Find the vehicle by its number and see past work|Open a job card with the problem and an estimate|Bill the parts used and the labour|Note the next service day; switch SMS on and the customer hears before it'],
                'M09 M12 M34 M41', 'M14 M15 M33 M36 M79'],
            'mosque' => ['community', 'M48', ['দাতা, দান, ইমাম-মুয়াজ্জিনের বেতন আর মসজিদের খরচের স্বচ্ছ হিসাব। চাইলে মুসল্লিদের জন্য পাবলিক হিসাব।', 'Clear accounts of donors, donations, imam and muazzin pay and mosque costs, with an optional public page.'],
                ['দাতা|দান|খরচের তহবিল|কমিটি|ইমাম ও মুয়াজ্জিনের বেতন|পাবলিক হিসাব', 'Donors|Donations|Expense funds|Committee|Imam and muazzin pay|Public accounts'],
                ['দাতা আর মাসিক চাঁদা যোগ করুন|জুমার কালেকশন আর দান লিখুন, রসিদ দিন|বিদ্যুৎ, বেতন আর মেরামতের খরচ লিখুন|মাসের হিসাব কমিটিকে দেখান, QR দিয়ে পাবলিক পাতা খুলুন', 'Add donors and monthly pledges|Record Friday collections and donations and give receipts|Record electricity, salaries and repairs|Show the month to the committee and open a public page by QR'],
                'M09 M33 M34 M35 M41', 'M36 M79'],
            'cooperative' => ['community', 'M49', ['সমিতির সদস্য, মাসিক চাঁদা, বাকি, সভা আর তহবিলের হিসাব।', 'Members, monthly contributions, dues, meetings and fund reports for associations.'],
                ['সদস্য|চাঁদা|বাকি|সভা|তহবিলের রিপোর্ট|লাভ ভাগ', 'Members|Contributions|Dues|Meetings|Fund reports|Profit sharing'],
                ['সদস্য আর মাসিক চাঁদার হার যোগ করুন|চাঁদা নিন, কার বাকি দেখুন, চাইলে SMS-এ তাগাদা দিন|সভার সিদ্ধান্ত আর খরচ লিখুন|তহবিলের রিপোর্ট সবাইকে দেখান', 'Add members and the monthly rate|Collect contributions, see who owes and send an SMS reminder if you like|Record meeting decisions and costs|Share the fund report with everyone'],
                'M41', 'M33 M34 M36 M79'],
            'apartment' => ['community', 'M50', ['ফ্ল্যাট মালিক সমিতির সার্ভিস চার্জ, রক্ষণাবেক্ষণ, রিজার্ভ তহবিল আর নোটিশ।', 'Service charges, maintenance, reserve fund and notices for apartment owners\' associations.'],
                ['ফ্ল্যাট|মালিক|সার্ভিস চার্জ|রক্ষণাবেক্ষণ|আদায়|নোটিশ ও মাসের হিসাব', 'Units|Owners|Service charges|Maintenance|Collections|Notices and monthly accounts'],
                ['ফ্ল্যাট আর মালিক যোগ করুন|প্রতি মাসের সার্ভিস চার্জ নিজে থেকে তৈরি হয়|লিফট, জেনারেটর আর পাহারাদারের খরচ লিখুন|কার কত বাকি দেখুন, সবাইকে নোটিশ পাঠান', 'Add units and owners|Monthly service charges are created by themselves|Record lift, generator and guard costs|See who owes what and send notices to all'],
                'M33 M41', 'M34 M36 M79'],
            'club' => ['community', 'M51', ['ক্লাব, এনজিও আর ট্রাস্টের সদস্য, দান, কর্মসূচি আর তহবিলের হিসাব।', 'Members, donations, programmes and fund accounts for clubs, NGOs and trusts.'],
                ['সদস্য|দান|কর্মসূচি|তহবিলের হিসাব|বার্ষিক রিপোর্ট', 'Members|Donations|Programmes|Fund accounting|Annual report'],
                ['সদস্য আর দাতা যোগ করুন|দান কোন তহবিলের তা লিখুন|কর্মসূচির খরচ তহবিল থেকে লিখুন|বছর শেষে বার্ষিক রিপোর্ট বানান', 'Add members and donors|Record which fund each donation is for|Charge programme costs to a fund|Make the annual report at year end'],
                'M41', 'M33 M34 M36 M79'],
            'personal' => ['personal', 'M52', ['নিজের আয়, খরচ, বাজেট, সঞ্চয়ের লক্ষ্য আর ধার দেওয়া-নেওয়ার হিসাব। বিনামূল্যে।', 'Your own income, spending, budget, savings goals and money lent or borrowed. Free.'],
                ['আয়|খরচ|ব্যক্তিগত অ্যাকাউন্ট|বাজেট|সঞ্চয়ের লক্ষ্য|ধার দেওয়া-নেওয়া', 'Income|Expenses|Personal accounts|Budget|Savings goals|Money lent and borrowed'],
                ['ক্যাশ, ব্যাংক, bKash আর Nagad অ্যাকাউন্ট যোগ করুন|আয় আর খরচ লিখুন, ছবিও রাখা যায়|মাসের বাজেট ঠিক করুন, বেশি হলে সতর্কতা পান|কোথায় কত খরচ হলো চার্টে দেখুন', 'Add cash, bank, bKash and Nagad accounts|Record income and spending, with photos if you like|Set a monthly budget and get an alert when you go over|See where the money went on a chart'],
                'M41', 'M33 M34 M36'],
            'family' => ['personal', 'M53', ['পরিবারের সবাই মিলে বাজেট আর খরচের হিসাব, কে কত দিল ভাগ করে।', 'A shared family budget and spending, split by who paid what.'],
                ['পরিবারের সদস্য|যৌথ বাজেট|খরচ ভাগ|রিপোর্ট', 'Family members|Shared budget|Expense split|Reports'],
                ['পরিবারের সদস্যদের যোগ করুন|মাসের বাজার, বিল আর পড়ার খরচের বাজেট দিন|যে খরচ করল সে নিজের মোবাইলে লিখুক|মাস শেষে কে কত দিল আর কত বাঁচল দেখুন', 'Add family members|Set a budget for groceries, bills and school costs|Whoever spends writes it on their own phone|See who paid what and what was saved at month end'],
                'M41 M52', 'M36'],
            'mess' => ['personal', 'M54', ['মেসের মিল, বাজার, মিল রেট আর মাস শেষে কে কত দেবে, নিজে থেকে হিসাব।', 'Meals, bazar, meal rate and who owes what at month end, worked out for you.'],
                ['সদস্য|মিলের হিসাব|বাজার|মিল রেট|মাস শেষের হিসাব', 'Members|Meal entry|Bazar|Meal rate|Monthly settlement'],
                ['মেসের সদস্য যোগ করুন|প্রতিদিন কে কয়টা মিল খেল লিখুন|বাজারের খরচ আর কে বাজার করল লিখুন|মাস শেষে মিল রেট আর প্রত্যেকের পাওনা দেখুন', 'Add mess members|Record each day\'s meals per person|Record bazar costs and who shopped|See the meal rate and each person\'s share at month end'],
                'M41', 'M36'],
            'landlord' => ['personal', 'M55', ['বাড়ি, ফ্ল্যাট, ভাড়াটিয়া, মাসিক ভাড়া, বিল আর জামানতের হিসাব।', 'Properties, flats, tenants, monthly rent, utilities and deposits.'],
                ['বাড়ি|ফ্ল্যাট / ইউনিট|ভাড়াটিয়া|ভাড়ার তালিকা|আদায়|বিল ও মেরামত', 'Properties|Units|Tenants|Rent schedule|Collections|Utilities and repairs'],
                ['বাড়ি আর ফ্ল্যাট যোগ করুন|ভাড়াটিয়া, চুক্তি আর জামানত লিখুন|মাসের শুরুতে চুক্তি ধরে ভাড়ার বিল করুন, চাইলে SMS-এ তাগাদা দিন|কোন ফ্ল্যাট খালি, কার কত বাকি দেখুন', 'Add properties and units|Record tenants, agreements and deposits|Make the rent bills from the agreements each month; send an SMS reminder if you like|See empty units and who owes what'],
                'M33 M34 M41', 'M36'],
            'assistant' => ['personal', 'M56', ['বিলের তারিখ, কাগজের মেয়াদ, কাজের তালিকা, জন্মদিন আর ব্যক্তিগত ক্যালেন্ডার এক জায়গায়।', 'Bill dates, last days of papers, a to-do list, birthdays and a personal calendar in one place.'],
                ['কাজ|বিলের তারিখ|কাগজ ও মেয়াদ|জন্মদিন ও ক্যালেন্ডার', 'Tasks|Bill dates|Documents|Birthdays and calendar'],
                ['কাজের তালিকা বানান বা মুখে বলুন|বিদ্যুৎ, স্কুল বা কিস্তির তারিখের আগে মনে করিয়ে দেওয়া হয়|জরুরি কাগজের মেয়াদ ও ছবি রাখুন, এনক্রিপ্ট করা থাকে|জন্মদিন, বিল, কাগজ আর কাজ এক ক্যালেন্ডারে দেখুন', 'Make a task list, or just say it|Get a reminder before the day of electricity, school or an instalment|Keep last days and photos of important papers, encrypted|See birthdays, bills, papers and tasks in one calendar'],
                'M34 M36 M41', ''],
            'poultry' => ['farm', 'M57', ['প্রতিটা ব্যাচের মুরগি, খাবার, মৃত্যু, টিকা আর ডিম বা মুরগি বিক্রির হিসাব।', 'Feed, deaths, vaccines and egg or bird sales for each flock.'],
                ['ব্যাচ / ফ্লক|খাবার|মৃত্যু|টিকা|ডিম ও মুরগি বিক্রি', 'Flocks|Feed|Mortality|Vaccination|Egg and bird sales'],
                ['নতুন ব্যাচের বাচ্চা আর দাম লিখুন|রোজ খাবার আর মৃত্যুর সংখ্যা লিখুন|টিকার দিনের আগে সতর্কতা পান|ডিম বা মুরগি বেচে ব্যাচ ধরে লাভ দেখুন', 'Record a new batch of chicks and their cost|Write daily feed and deaths|Get an alert before each vaccine date|Sell eggs or birds and see profit per batch'],
                'M05 M09 M33 M41', 'M15 M36 M79'],
            'dairy' => ['farm', 'M58', ['গাভী, দুধ উৎপাদন, খাবার, চিকিৎসা আর দুধ বিক্রির হিসাব।', 'Cows, milk yield, feed, health and milk sales.'],
                ['গরু|দুধ উৎপাদন|খাবার|চিকিৎসা|দুধ বিক্রি', 'Animals|Milk production|Feed|Health|Milk sales'],
                ['প্রতিটা গরুর তথ্য যোগ করুন|সকাল-বিকাল দুধের পরিমাণ লিখুন|খাবার আর চিকিৎসার খরচ লিখুন|রোজের গ্রাহকের মাসের দুধের বিল করুন, গাভী ধরে খরচ ও লাভ দেখুন', 'Add each cow\'s details|Record morning and evening milk|Record feed and vet costs|Make the monthly milk bill of daily customers and see cost and profit by cow'],
                'M05 M09 M33 M41', 'M15 M36 M79'],
            'fish' => ['farm', 'M85', ['পুকুর বা ঘের ধরে পোনা, খাবার, ঔষধ, মাছ ধরা আর বিক্রির হিসাব। হ্যাচারিতে রেণু আর পোনা উৎপাদনও।', 'Fry, feed, treatment, harvest and sales for each pond or gher, plus spawn and fry for hatcheries.'],
                ['পুকুর / ঘের|চাষের চক্র|খাবার ও ঔষধ|মাছ ধরা ও বিক্রি|হ্যাচারি|চক্রের লাভ', 'Ponds|Culture cycles|Feed and treatment|Harvest and sales|Hatchery|Cycle profit'],
                ['পুকুর বা ঘের আর তার আয়তন যোগ করুন|পোনা ছাড়ার দিন প্রজাতি আর সংখ্যা লিখুন|রোজ খাবার, ঔষধ আর মাঝে মাঝে নমুনা ওজন লিখুন|মাছ বেচে চক্র ধরে কেজিপ্রতি খরচ আর লাভ দেখুন', 'Add each pond or gher and its size|Record the species and number of fry on stocking day|Write daily feed, treatment and sample weights now and then|Sell the fish and see cost per kg and profit per cycle'],
                'M05 M09 M41', 'M15 M36 M79'],
            'cattle' => ['farm', 'M59', ['গরু মোটাতাজাকরণের ব্যাচ, কেনা, খাবারের খরচ, ওজন আর বিক্রি।', 'Batches, purchase, feed cost, weight and sale for cattle fattening.'],
                ['গরুর ব্যাচ|কেনা|খাবারের খরচ|ওজন|বিক্রি', 'Animal batches|Purchase|Feed cost|Weight|Sales'],
                ['হাট থেকে কেনা গরু আর দাম লিখুন|খাবারের খরচ ব্যাচ ধরে লিখুন|মাসে মাসে ওজন লিখে বৃদ্ধি দেখুন|কোরবানির হাটে বেচে প্রতিটা গরুর লাভ দেখুন', 'Record cattle bought at the market and their price|Record feed cost per batch|Write the weight each month and see the gain|Sell at the Eid market and see profit per animal'],
                'M09 M33 M41', 'M05 M15 M36 M79'],
            'feed' => ['shop', 'M60', ['ফিড আর পশু ওষুধের দোকানের ব্যাচ, মেয়াদ, খামারির বাকি আর কোম্পানির পাওনা।', 'Batches, expiry, farmers\' credit and company dues for feed and vet medicine shops.'],
                ['ব্যাচ ও মেয়াদ|খামারির বাকি|কোম্পানির পাওনা|লাইসেন্স', 'Batch and expiry|Credit to farmers|Company dues|Licence'],
                ['কোম্পানি থেকে মাল কিনুন, ব্যাচ আর মেয়াদ দিন|POS-এ বিক্রি করুন, খামারিকে বাকিতে দিন|মেয়াদ শেষের আগে সতর্কতা পান|কোম্পানির পাওনা আর খামারির বাকি মিলিয়ে দেখুন', 'Buy from companies with batch and expiry|Sell at the POS and give credit to farmers|Get alerts before expiry|Match company dues against farmers\' credit'],
                'M09 M11 M12 M14 M34', 'M15 M36 M79'],
            'ricemill' => ['make', 'M61', ['ধান নেওয়া, ভাঙানো, গুদামে রাখা, লট আর ভাড়ার হিসাব।', 'Intake, milling, storage, lots and charges for rice mills and cold storage.'],
                ['ধান কেনা|ধান থেকে চাল|হিমাগারের বস্তা|বস্তা ছাড়|বস্তার ভাড়া|মিল ও হিমাগারের খরচ|লাইসেন্স', 'Paddy buying|Milling|Sacks in storage|Sacks out|Sack rent|Mill and storage costs|Licence'],
                ['ধান কিনুন, শুকান, ভাঙান: কত চাল, কুঁড়া আর খুদ হলো দেখুন|কৃষকের বস্তা ঘর ও লট ধরে রাখুন, স্লিপ দিন|বস্তা ছাড়ার সময় ভাড়া নিন, মৌসুম শেষে বাকি আদায় করুন|বিদ্যুৎ, শ্রমিক ও মেরামতের খরচ আর লাইসেন্সের মেয়াদ এক জায়গায় রাখুন', 'Buy, dry and mill paddy and see how much rice, bran and broken rice came|Keep farmers\' sacks by room and lot, with a slip|Take the rent when sacks leave and collect the rest after the season|Keep costs of electricity, labour and repairs, and the end dates of licences, in one place'],
                'M09 M34 M41', 'M11 M12 M15 M36 M79'],
            'clothing' => ['shop', 'M62', ['কাপড়ের দোকানের সাইজ-রং আর টেইলারিংয়ের মাপ, অর্ডার, ফিটিং ও ডেলিভারি।', 'Sizes and colours for clothing shops, and measurements, orders, fittings and delivery for tailoring.'],
                ['সাইজ ও রং|মাপ|টেইলারিং অর্ডার|ফিটিং|ডেলিভারি|দর্জির মজুরি', 'Variants and sizes|Measurements|Tailoring orders|Fittings|Delivery|Tailor wages'],
                ['পণ্যের সাইজ আর রং ধরে স্টক রাখুন|গ্রাহকের মাপ রাখুন, পরের বার আবার লাগে না|অর্ডার নিন, অগ্রিম লিখুন, ডেলিভারির তারিখ দিন|দর্জির মজুরি আর বাকি দেখুন', 'Keep stock by size and colour|Save customer measurements for next time|Take orders with advance and a delivery date|See tailor wages and dues'],
                'M09 M12 M14 M41', 'M15 M34 M36 M79'],
            'electronics' => ['shop', 'M63', ['মোবাইল আর ইলেকট্রনিক্সের IMEI, ওয়ারেন্টি, মেরামত, পুরনো ফোন আর কিস্তি।', 'IMEI, warranty, repairs, used phones and instalments for mobile and electronics shops.'],
                ['IMEI / সিরিয়াল|ওয়ারেন্টি|মেরামতের অর্ডার|পুরনো ফোন|কিস্তিতে বিক্রি', 'IMEI and serial|Warranty|Repair orders|Used phones|Instalment sales'],
                ['IMEI বা সিরিয়াল দিয়ে মাল তুলুন|POS-এ বিক্রি করুন, ওয়ারেন্টি কার্ড দিন|মেরামতের ফোন নিন, SMS চালু করলে তৈরি হওয়ার খবর যায়|কিস্তির বাকি আর মেরামতের আয় দেখুন', 'Stock items by IMEI or serial|Sell at the POS with a warranty card|Take in repairs; switch SMS on and the customer hears when it is ready|See instalment dues and repair income'],
                'M09 M12 M14 M34 M41', 'M15 M36 M79'],
            'repair' => ['service', null, ['এসি, টিভি, ফ্রিজ, মোবাইল, ইলেকট্রিক আর প্লাম্বিংয়ের মেরামত। হিসাবডালির সেবা বুকিং থেকে আসা কাজের job card, আর দোকানে আসা কাজের বিল, parts আর বাকি এক জায়গায়।', 'Repairs for AC, TV, fridge, mobile, electrical and plumbing. Job cards for work booked through HisabDali, and bills, parts and dues for work that comes to your shop, in one place.'],
                ['জব কার্ড|সেবা বুকিং|আমার দাম|কোটেশন|পার্টস স্টক|ওয়ারেন্টি', 'Job cards|Service bookings|My prices|Quotations|Parts stock|Warranty'],
                ['আপনার সেবা, এলাকা, দাম আর খালি সময় দিন; হিসাবডালির যাচাইয়ের পর বুকিং নেওয়া যায়|বুকিং নিলে job card নিজে খোলে; দোকানে আসা কাজের বিল বিক্রির পাতায় করুন|কাজ দেখে দাম জানান, ক্রেতা মানলে কাজ; বিলে দেওয়া parts স্টক থেকে নিজে কমে|কাজ শেষে বিল দিন, আয় আর বাকি নিজে হিসাবে ওঠে', 'Add your services, area, prices and free time; bookings open after HisabDali has checked you|A job card opens by itself when you accept a booking; bill shop jobs on the sales page|Send a price after looking; work goes on once the customer agrees, and parts on the bill come out of stock|Bill when the job is done; income and dues are recorded by themselves'],
                'M09 M12 M41 M81', 'M14 M15 M33 M34 M36 M79'],
            'hardware' => ['shop', 'M64', ['রড, সিমেন্ট, টাইলস আর নির্মাণ সামগ্রীর বড় অর্ডার, ডেলিভারি আর বাকি বিক্রি।', 'Bulk quotes, delivery and credit sales for rod, cement, tiles and building materials.'],
                ['বড় অর্ডারের কোটেশন|ডেলিভারি|বাকিতে বিক্রি|কোম্পানির দাম বদল', 'Bulk quotes|Delivery|Credit sales|Company price changes'],
                ['টন, ব্যাগ, হাজার বা ফুট ধরে মাল রাখুন|ঠিকাদারকে কোটেশন দিন, চালানে সোজা সাইটে ডেলিভারি|কোন সাইটে কত বাকি দেখুন, ক্রেডিট লিমিট মেনে চলুন|কোম্পানি দাম বদলালে নতুন দাম এক জায়গায় দিন', 'Keep goods by ton, bag, thousand or foot|Quote contractors and deliver straight to the site on a challan|See what is owed by site and respect credit limits|Update company price changes in one place'],
                'M09 M11 M12 M14', 'M15 M36 M79'],
            'mfs_agent' => ['shop', 'M65', ['bKash, Nagad, রকেট এজেন্টের ফ্লোট, ক্যাশ ইন-আউটের খাতা আর কমিশন। শুধু হিসাব রাখে, টাকা পাঠায় না।', 'Float, cash in and out records and commission for bKash, Nagad and Rocket agents. It only records; it never moves money.'],
                ['ফ্লোটের খাতা|ক্যাশ ইন / আউট|কমিশন|মিলানো|ফ্লেক্সিলোড ও রিচার্জ', 'Float ledger|Cash in and out|Commissions|Reconciliation|Flexiload and recharge'],
                ['দিনের শুরুতে হাতের ক্যাশ আর ফ্লোট লিখুন|প্রতিটা ক্যাশ ইন-আউট দ্রুত লিখুন|ফ্লোট কমে গেলে সতর্কতা পান|দিন শেষে মিলিয়ে কমিশন দেখুন', 'Write opening cash and float|Record each cash in and out quickly|Get an alert when float runs low|Reconcile at day end and see commission'],
                'M41', 'M36'],
            'books' => ['shop', 'M66', ['বই আর স্টেশনারির টাইটেল, স্কুলের বড় অর্ডার আর মৌসুমের চাহিদা।', 'Titles, school orders and season demand for books and stationery.'],
                ['টাইটেল / SKU|স্কুলের অর্ডার|মৌসুমের চাহিদা', 'Titles and SKUs|School orders|Season demand'],
                ['বই আর স্টেশনারি টাইটেল ধরে রাখুন|স্কুলের তালিকা ধরে বড় অর্ডার নিন|বছরের শুরুর মৌসুমে কী বেশি লাগে দেখুন|POS-এ বিক্রি আর লাভ দেখুন', 'Keep books and stationery by title|Take bulk orders from school lists|See what sells most at the start of the year|Sell at the POS and see profit'],
                'M09 M12 M14', 'M15 M36 M79'],
            'pharmacy' => ['shop', 'M83', ['ওষুধের brand আর generic নাম, ব্যাচ, মেয়াদ, পাতা ধরে বিক্রি, কোম্পানির পাওনা আর ড্রাগ লাইসেন্স।', 'Brand and generic names, batches, expiry, selling by the strip, company dues and the drug licence.'],
                ['ওষুধ|generic দিয়ে খোঁজ|ব্যাচ ও মেয়াদ|কোম্পানির পাওনা|লাইসেন্স', 'Medicines|Generic search|Batch and expiry|Company dues|Licences'],
                ['কোম্পানি থেকে ওষুধ কিনুন, ব্যাচ আর মেয়াদ দিন|POS-এ বাক্স, পাতা বা পিস ধরে বিক্রি করুন, ছোট রসিদ দিন|generic নাম দিয়ে খুঁজে অন্য brand দেখান|মেয়াদ শেষের আগে সতর্কতা পান, ফেরত দেওয়ার তালিকা বানান', 'Buy medicines from the company with batch and expiry|Sell by box, strip or piece at the POS and print a small receipt|Search by generic name to show other brands|Get an alert before expiry and make a return list'],
                'M09 M11 M12 M14 M34', 'M15 M36 M79'],
            'bakery' => ['make', 'M67', ['রেসিপি, প্রতিদিনের উৎপাদন, মেয়াদ, নষ্ট হওয়া আর অনুষ্ঠানের অর্ডার।', 'Recipes, daily production, shelf life, waste and event orders.'],
                ['রেসিপি|উৎপাদনের ব্যাচ|মেয়াদ|নষ্ট|অনুষ্ঠানের অর্ডার|আউটলেটে সরবরাহ', 'Recipes|Production batch|Shelf life|Waste|Event orders|Outlet supply'],
                ['রেসিপিতে ময়দা, চিনি, ঘি কতটা লাগে দিন|প্রতিদিন কত পিস বানালেন লিখুন, কাঁচামাল নিজে কাটে|মেয়াদ পেরোনো আর নষ্ট মাল লিখুন|POS-এ বিক্রি করুন, অনুষ্ঠানের অর্ডার নিন', 'Set how much flour, sugar and ghee each recipe uses|Record pieces made each day; raw materials are taken out|Record expired and wasted goods|Sell at the POS and take event orders'],
                'M09 M12 M14 M41', 'M15 M36 M79'],
            'catering' => ['service', 'M68', ['বিয়ে আর অনুষ্ঠানের বুকিং, মেনু, বাজার, কর্মী আর অনুষ্ঠানের বিল।', 'Bookings, menus, procurement, staff and billing for weddings and events.'],
                ['অনুষ্ঠান বুকিং|মেনু / প্যাকেজ|বাজার ও কেনা|কর্মী|অনুষ্ঠানের বিল', 'Event booking|Menu and package|Procurement|Staff|Event billing'],
                ['তারিখ, অতিথি সংখ্যা আর প্যাকেজ দিয়ে বুকিং নিন|অগ্রিম নিন, তারিখ ক্যালেন্ডারে আটকে যায়|বাজার আর কর্মীর খরচ অনুষ্ঠান ধরে লিখুন|অনুষ্ঠান শেষে বিল দিন, কত খরচ হলো দেখুন', 'Take a booking with date, guests and package|Take an advance; the date is blocked on the calendar|Record bazar and staff costs per event|Bill after the event and see what it cost'],
                'M09 M33 M41', 'M34 M36 M79'],
            'hotel' => ['service', 'M69', ['রুম, বুকিং, চেক-ইন-আউট, অতিথির বিল আর হাউসকিপিং।', 'Rooms, reservations, check-in and out, guest billing and housekeeping.'],
                ['রুম|বুকিং|চেক-ইন / চেক-আউট|অতিথির বিল|হাউসকিপিং|অনলাইন এজেন্টের কমিশন', 'Rooms|Reservations|Check-in and out|Guest billing|Housekeeping|Online agent commission'],
                ['রুম আর ভাড়া যোগ করুন|বুকিং নিন, কোন রুম খালি ক্যালেন্ডারে দেখুন|চেক-ইনে অতিথির তথ্য, খাবার আর সেবা বিলে যোগ হয়|চেক-আউটে বিল দিন, রুম ধরে আয় দেখুন', 'Add rooms and rates|Take bookings and see free rooms on a calendar|Check guests in; food and services go on the bill|Bill at check-out and see income per room'],
                'M09 M12 M14 M33 M41', 'M36 M79'],
            'restaurant' => ['service', 'M82', ['রেস্টুরেন্ট আর ভাতের হোটেলের মেনু, টেবিলের অর্ডার, রান্নাঘরের স্লিপ, রেসিপি ধরে কাঁচামাল আর দিন শেষের হিসাব।', 'Menu, table orders, kitchen slips, raw material by recipe and day close for restaurants and food hotels.'],
                ['মেনু|টেবিল ও অর্ডার|রান্নাঘরের স্লিপ|রেসিপি|বাজার ও নষ্ট|দিন শেষের হিসাব', 'Menu|Tables and orders|Kitchen slips|Recipes|Daily market and waste|Day close'],
                ['মেনুর খাবার, দাম আর চাইলে VAT ও সার্ভিস চার্জ বসান|টেবিল বা পার্সেলের অর্ডার নিন, রান্নাঘরে স্লিপ যায়|বিল দিলে রেসিপি ধরে কাঁচামালের স্টক নিজে কমে|দিন শেষে ক্যাশ, কার্ড আর বিকাশ মিলিয়ে দেখুন', 'Add your dishes and prices, and set VAT and a service charge if you charge them|Take table or parcel orders and send a slip to the kitchen|When you bill, raw material stock goes down by the recipe|At day close match cash, card and bKash'],
                'M09 M12 M14 M41', 'M15 M33 M34 M36 M79'],
            'factory' => ['make', 'M70', ['ছোট কারখানার কাঁচামাল, উৎপাদন অর্ডার, তৈরি মাল আর খরচের হিসাব।', 'Raw materials, production orders, finished goods and costing for small factories.'],
                ['কাঁচামালের তালিকা (BOM)|উৎপাদন অর্ডার|কাঁচামাল|তৈরি মাল|খরচের হিসাব|ক্রেতার অর্ডার', 'Bill of materials|Production orders|Raw materials|Finished goods|Costing|Buyer orders'],
                ['এক পিস বানাতে কী কী লাগে তা দিন|উৎপাদন অর্ডার দিন, কাঁচামাল নিজে কাটে|তৈরি মাল স্টকে উঠে যায়|প্রতি পিসের খরচ আর লাভ দেখুন', 'Set what one piece needs|Raise a production order; raw materials are taken out|Finished goods go into stock|See cost and profit per piece'],
                'M09 M11 M12 M41', 'M15 M33 M36 M79'],
            'furniture' => ['make', 'M71', ['ডিজাইন ও কোটেশন, কাজের অর্ডার, কাঠ কাটা, ডেলিভারি আর কিস্তি।', 'Design and quotes, work orders, cutting, delivery and instalments.'],
                ['ডিজাইন ও কোটেশন|কাজের অর্ডার|কাঠ কাটা|ডেলিভারি|কিস্তি', 'Design and quote|Work orders|Material cutting|Delivery|Instalments'],
                ['ছবি আর মাপ দিয়ে কোটেশন দিন|অগ্রিম নিয়ে কাজের অর্ডার খুলুন|কাঠ আর হার্ডওয়্যার কতটা গেল লিখুন|ডেলিভারি দিয়ে বাকি কিস্তিতে নিন', 'Quote with a photo and measurements|Open a work order with an advance|Record wood and hardware used|Deliver and take the rest in instalments'],
                'M09 M12 M14 M41', 'M15 M36 M79'],
            'brick' => ['make', 'M72', ['ইটভাটার উৎপাদন লট, কয়লা ও শ্রমিক, ইটের স্টক, বিক্রি আর খরচ।', 'Production lots, fuel and labour, brick stock, dispatch and costing for brick kilns.'],
                ['উৎপাদন লট|কয়লা ও শ্রমিক|স্টক|মাল ছাড়|খরচের হিসাব|পরিবেশ ছাড়পত্র', 'Production lots|Fuel and labour|Stock|Dispatch|Costing|Environment clearance'],
                ['প্রতিটা পোড়ানোর লট খুলুন|কয়লা আর শ্রমিকের খরচ লট ধরে লিখুন|কত নম্বর ইট কত হলো স্টকে তুলুন|ট্রাকে ইট ছেড়ে বিল দিন, প্রতি হাজারের খরচ দেখুন', 'Open each firing lot|Record coal and labour per lot|Stock bricks by grade|Dispatch by truck, bill and see cost per thousand'],
                'M09 M12 M34 M41', 'M15 M36 M79'],
            'school' => ['edu_health', 'M73', ['ছাত্র, ক্লাস, বেতন, অভিভাবককে SMS আর শিক্ষকের বেতন।', 'Students, classes, fees, guardian SMS and teacher pay.'],
                ['ছাত্র|ক্লাস|বেতন নির্ধারণ|বেতন আদায়|অভিভাবকের SMS|শিক্ষকের বেতন', 'Students|Classes|Fee setup|Fee collection|Guardian SMS|Teacher pay'],
                ['ক্লাস আর ছাত্র যোগ করুন, চাইলে Excel থেকে|ক্লাস ধরে মাসিক বেতন ঠিক করুন|বেতন নিন, রসিদ দিন, বাকি থাকলে অভিভাবককে SMS|শিক্ষকের বেতন আর মাসের আয়-ব্যয় দেখুন', 'Add classes and students, from Excel if you like|Set the monthly fee by class|Collect fees with receipts; SMS guardians about dues|See teacher pay and the month\'s income and spending'],
                'M41', 'M36 M79'],
            'coaching' => ['edu_health', 'M74', ['ব্যাচ, ছাত্র, ক্লাসের সময়, বেতন আর হাজিরা।', 'Batches, students, class schedule, fees and attendance.'],
                ['ব্যাচ|ছাত্র|ক্লাসের সময়সূচি|বেতন|হাজিরা', 'Batches|Students|Class schedule|Fees|Attendance'],
                ['ব্যাচ আর সময় ঠিক করুন|ছাত্র ভর্তি করুন, বেতন দিন|প্রতিদিন হাজিরা নিন|বাকি বেতনের তাগাদা SMS-এ পাঠান', 'Set batches and times|Admit students and set fees|Take attendance each day|Send SMS reminders for unpaid fees'],
                'M41', 'M36 M79'],
            'tutor' => ['edu_health', 'M75', ['প্রাইভেট পড়ানোর ছাত্র, ক্লাসের দিন আর মাসিক বেতনের হিসাব।', 'Students, sessions and monthly fees for private tutors.'],
                ['ছাত্র|ক্লাস|মাসিক বেতন|পেমেন্টের খোঁজ', 'Students|Sessions|Monthly fees|Payment tracking'],
                ['ছাত্র আর মাসিক বেতন যোগ করুন|কোন দিন পড়ালেন লিখুন|বেতন পেলে লিখুন|কে বাকি রাখল এক নজরে দেখুন', 'Add students and monthly fees|Record the days you taught|Record fees when paid|See who still owes at a glance'],
                'M41', 'M36'],
            'doctor' => ['edu_health', 'M76', ['ডাক্তারের চেম্বারের অ্যাপয়েন্টমেন্ট, রোগীর সিরিয়াল, ভিজিটের বিল আর ফলো-আপ।', 'Appointments, patient queue, visit billing and follow-up for doctors\' chambers.'],
                ['অ্যাপয়েন্টমেন্ট|রোগীর সিরিয়াল|ভিজিটের বিল|ফলো-আপ', 'Appointments|Patient queue|Visit billing|Follow-up'],
                ['সিরিয়াল নম্বর দিয়ে অ্যাপয়েন্টমেন্ট নিন|কে এসেছেন, কে ভেতরে আর কতজন বাকি দেখুন, পরের জনকে ডাকুন|ভিজিট ফি নিন, রসিদ দিন|আবার কবে আসবেন লিখে রাখুন, ফলো-আপের তালিকা থেকে সেই দিনের সিরিয়াল দিন', 'Take appointments by serial number|See who is here, who is inside and how many wait, and call the next one|Take the visit fee with a receipt|Note when to come again and give the serial of that day from the follow-up list'],
                'M41', 'M36 M79'],
            'diagnostic' => ['edu_health', 'M77', ['টেস্টের দাম, বিল, রিপোর্ট প্রস্তুত আর দেওয়ার খোঁজ, রেফারিং ডাক্তার আর রিএজেন্টের স্টক।', 'Test prices, bills, which reports are ready or handed over, referring doctors and reagent stock.'],
                ['টেস্টের তালিকা|বিল|রিপোর্ট দেওয়া|রেফারিং ডাক্তার|রিএজেন্ট ও কিট', 'Tests|Billing|Report handover|Referring doctors|Reagents and kits'],
                ['টেস্ট আর দাম যোগ করুন|টেস্ট বেছে বিল দিন, টাকা নিন|রিপোর্ট প্রস্তুত হলে টিক দিন, দেওয়া হলে লিখুন|কোন ডাক্তারের কথায় কয়টা বিল এল আর রিএজেন্ট কতটা আছে দেখুন', 'Add tests and prices|Pick the tests, make the bill and take the money|Tick a report when it is ready and note when it is handed over|See how many bills came through each doctor and how much reagent is left'],
                'M09 M41', 'M36 M79'],
            'vet' => ['edu_health', 'M78', ['পশু রোগী, ভিজিট, টিকা, ওষুধ আর বিল।', 'Animal patients, visits, vaccination, medicines and billing.'],
                ['পশু রোগী|ভিজিট|টিকা|ওষুধ|বিল', 'Animal patients|Visits|Vaccination|Medicines|Billing'],
                ['পশু আর মালিকের তথ্য যোগ করুন|ভিজিটে কী চিকিৎসা দিলেন লিখুন|ওষুধ POS-এ বিক্রি, স্টক নিজে কমে|পরের টিকার দিন দেখুন, চাইলে আগেই মালিককে SMS দিন', 'Add the animal and its owner|Record the treatment at each visit|Sell medicines at the POS; stock goes down by itself|See the next vaccine days and send the owner an SMS before them if you like'],
                'M09 M12 M14 M41', 'M36 M79'],
        ];
    }

    /** One business type with its guide, or null. */
    public static function find(string $code): ?array
    {
        foreach (SiteContent::businessTypes() as $type) {
            if ($type['code'] === $code) {
                return self::build($type);
            }
        }

        return null;
    }

    /** All types with their group, optionally filtered by group and search words. */
    /**
     * Module codes of a type, for switching modules on when a business is
     * made (M31.02): its own modules ("M05–M08" means M05 to M08), the ones
     * on from the start and the optional ones. Null for an unknown type.
     *
     * @return array{own: list<string>, signup: list<string>, optional: list<string>}|null
     */
    public static function moduleCodes(string $code): ?array
    {
        $row = self::rows()[$code] ?? null;

        if ($row === null) {
            return null;
        }

        $own = [];

        if ($row[1] && preg_match('/^M(\d+)(?:–M(\d+))?$/u', $row[1], $m)) {
            foreach (range((int) $m[1], (int) ($m[2] ?? $m[1])) as $n) {
                $own[] = sprintf('M%02d', $n);
            }
        }

        return [
            'own' => $own,
            'signup' => array_values(array_filter(explode(' ', $row[5]))),
            'optional' => array_values(array_filter(explode(' ', $row[6]))),
        ];
    }

    public static function all(?string $group = null, string $query = ''): array
    {
        $query = mb_strtolower(trim($query));
        $rows = self::rows();

        return array_values(array_filter(array_map(fn (array $t) => $t + ['group' => $rows[$t['code']][0]], SiteContent::businessTypes()),
            function (array $t) use ($group, $query) {
                if ($group && $t['group'] !== $group) {
                    return false;
                }

                return $query === '' || str_contains(mb_strtolower($t['bn'].' '.$t['en']), $query);
            }));
    }

    private static function build(array $type): array
    {
        [$group, $own, $intro, $menus, $steps, $signup, $optional] = self::rows()[$type['code']];
        $names = self::modules();
        $mods = fn (string $list) => array_map(fn ($m) => ['bn' => $names[$m][0], 'en' => $names[$m][1]], array_filter(explode(' ', $list)));

        return $type + [
            'group' => $group,
            'own' => $own,
            'intro' => ['bn' => $intro[0], 'en' => $intro[1]],
            'menus' => array_map(fn ($bn, $en) => ['bn' => $bn, 'en' => $en], explode('|', $menus[0]), explode('|', $menus[1])),
            'steps' => array_map(fn ($bn, $en) => ['bn' => $bn, 'en' => $en], explode('|', $steps[0]), explode('|', $steps[1])),
            'signup' => $mods($signup),
            'optional' => $mods($optional),
        ];
    }
}
