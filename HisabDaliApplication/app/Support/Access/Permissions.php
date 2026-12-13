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
                'core.registry.module.update' => [['মডিউল চালু বা বন্ধ', 'Switch modules on or off'], true],
            ]],
            'core.party' => [['পার্টি ও বাকি', 'Parties and dues'], 'M10', [
                'core.party.party.view' => [['পার্টি দেখা', 'View parties'], false],
                'core.party.party.create' => [['পার্টি যোগ', 'Add parties'], false],
                'core.party.party.update' => [['পার্টি বদল', 'Edit parties'], false],
                'core.party.party.delete' => [['পার্টি মুছে ফেলা', 'Delete parties'], true],
                'core.ledger.dues.view' => [['পুরো বাকির তালিকা দেখা', 'View the full dues list'], false],
            ]],
            'core.sales' => [['বিক্রি', 'Sales'], 'M12', [
                'core.sales.sale.view' => [['বিক্রি দেখা', 'View sales'], false],
                'core.sales.sale.create' => [['বিক্রি লেখা', 'Record sales'], false],
                'core.sales.collection.create' => [['টাকা আদায় লেখা', 'Record collections'], false],
                'core.sales.sale.reverse' => [['বিক্রি বাতিল (উল্টো এন্ট্রি)', 'Reverse a sale'], false],
                'core.sales.sale.export' => [['বিক্রির তালিকা প্রিন্ট বা Excel', 'Print or export sales'], false],
            ]],
            'core.purchase' => [['কেনা', 'Purchases'], 'M11', [
                'core.purchase.purchase.view' => [['কেনা দেখা', 'View purchases'], false],
                'core.purchase.purchase.create' => [['কেনা লেখা', 'Record purchases'], false],
                'core.purchase.payment.create' => [['সাপ্লায়ারকে টাকা দেওয়া লেখা', 'Record supplier payments'], false],
                'core.purchase.return.create' => [['কেনা ফেরত', 'Purchase returns'], false],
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
            ]],
            'core.ledger' => [['হিসাব, ক্যাশ ও ব্যাংক', 'Accounts, cash and bank'], 'M13', [
                'core.ledger.expense.view' => [['খরচ ও আয় দেখা', 'View expenses and income'], false],
                'core.ledger.expense.create' => [['খরচ ও আয় লেখা', 'Record expenses and income'], false],
                'core.ledger.account.view' => [['ক্যাশ ও ব্যাংকের হিসাব দেখা', 'View cash and bank accounts'], false],
                'core.ledger.account.create' => [['ক্যাশ ও ব্যাংকের হিসাব খোলা, টাকা সরানো', 'Open accounts and transfer money'], false],
                'core.ledger.loan.view' => [['ঋণ ও দাদন দেখা', 'View loans'], false],
                'core.ledger.loan.create' => [['ঋণ ও দাদন লেখা', 'Record loans'], false],
                'core.ledger.owner_money.create' => [['মালিকের টাকা আনা-নেওয়া', 'Owner money in and out'], true],
            ]],
            'core.report' => [['রিপোর্ট', 'Reports'], 'M23', [
                'core.report.dashboard.view' => [['ড্যাশবোর্ড দেখা', 'View the dashboard'], false],
                'core.report.money.view' => [['লাভ-ক্ষতি ও টাকার রিপোর্ট দেখা', 'View profit and money reports'], false],
                'core.report.report.export' => [['রিপোর্ট প্রিন্ট বা Excel', 'Print or export reports'], false],
            ]],
            'core.document' => [['কাগজপত্র ও ছবি', 'Documents and photos'], 'M34', [
                'core.document.document.view' => [['কাগজপত্র দেখা', 'View documents'], false],
                'core.document.document.create' => [['কাগজপত্র যোগ', 'Add documents'], false],
                'core.document.document.update' => [['কাগজপত্রের তথ্য বদলানো', 'Change document details'], false],
                'core.document.document.delete' => [['কাগজপত্র মুছে ফেলা', 'Delete documents'], false],
            ]],
            // Batch 3 (MS2): assets, operations, farm, crop cycles, labour and machinery, harvest.
            'core.asset' => [['সম্পদ', 'Assets'], 'M33', [
                'core.asset.asset.view' => [['সম্পদ দেখা', 'View assets'], false],
                'core.asset.asset.create' => [['সম্পদ যোগ', 'Add assets'], false],
                'core.asset.asset.update' => [['সম্পদ বদলানো ও বন্ধ করা', 'Change and close assets'], false],
                'core.asset.asset.delete' => [['সম্পদ মুছে ফেলা', 'Delete assets'], true],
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
            'agri.harvest' => [['ফসল তোলা', 'Harvest'], 'M08', [
                'agri.harvest.harvest.view' => [['ফসল তোলা দেখা', 'View harvests'], false],
                'agri.harvest.harvest.create' => [['ফসল তোলা লেখা', 'Enter harvests'], false],
                'agri.harvest.harvest.reverse' => [['ফসল তোলা ফেরত ও সংশোধন', 'Reverse and correct harvests'], false],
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
            'manager' => $notOwnerOnly,
            'data_entry' => [
                'core.business.profile.view', 'core.report.dashboard.view',
                'core.party.party.view', 'core.party.party.create',
                'core.sales.sale.view', 'core.sales.sale.create', 'core.sales.collection.create', 'core.sales.sale.export',
                'core.purchase.purchase.view', 'core.purchase.purchase.create', 'core.purchase.payment.create',
                'core.inventory.item.view', 'core.inventory.item.create',
                'core.ledger.expense.view', 'core.ledger.expense.create',
                'core.document.document.view', 'core.document.document.create',
                'core.inventory.stock.view',
                'core.asset.asset.view', 'core.asset.asset.create',
                'core.operation.reminder.view', 'core.operation.reminder.create', 'core.operation.reminder.update_own',
                'agri.farm.farm.view', 'agri.farm.plot.view', 'agri.farm.plot.create',
                'agri.crop_cycle.cycle.view', 'agri.crop_cycle.cycle.create', 'agri.crop_cycle.cycle.update_own',
                'agri.crop_cycle.activity.view', 'agri.crop_cycle.activity.create', 'agri.crop_cycle.activity.update_own',
                'agri.crop_cycle.schedule.view', 'agri.crop_cycle.schedule.create', 'agri.crop_cycle.schedule.update_own',
                'agri.labor.worker.view', 'agri.labor.worker.create', 'agri.labor.attendance.view', 'agri.labor.attendance.create',
                'agri.labor.attendance.update_own', 'agri.labor.wage.view', 'agri.labor.wage.pay',
                'agri.labor.machine.view', 'agri.labor.machine.create', 'agri.labor.machine_use.view',
                'agri.labor.machine_use.create', 'agri.labor.machine_use.update_own',
                'agri.harvest.harvest.view', 'agri.harvest.harvest.create',
            ],
            'viewer' => array_values(array_diff($views, ['core.business.member.view', 'core.business.role.view', 'core.business.audit_log.view'])),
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
