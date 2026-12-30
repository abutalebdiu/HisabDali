# ব্যাকআপ ও ফেরানো (HisabDali)

এই কাগজটা ছাপিয়ে রাখুন। যেদিন লাগবে, সেদিন হয়তো ওয়েবসাইট বা অ্যাডমিন পাতা কোনোটাই খুলবে না।

## ১. কী কী নিরাপদ জায়গায় রাখতে হবে

ব্যাকআপের ফাইলের ভেতরে `.env` থাকে না। `.env` ফাইলের এই লাইনগুলো কাগজে লিখে দুই জায়গায় রাখুন, ব্যাকআপের সাথে এক জায়গায় নয়:

```
APP_KEY
DATA_ENC_KEY
DATA_ENC_PREVIOUS_KEYS
LOOKUP_HMAC_KEY
HISAB_BACKUP_KEY
HISAB_BACKUP_OLD_KEYS
```

`HISAB_BACKUP_KEY` হারালে তালা দেওয়া ব্যাকআপ আর কেউ খুলতে পারবে না। বাকিগুলো হারালে ডাটাবেজ ফিরবে, কিন্তু NID, পেমেন্ট নম্বরের মতো তালা দেওয়া তথ্য পড়া যাবে না।

## ২. একবার বসানো (সার্ভারে)

দরকারি প্রোগ্রাম। `postgresql-client`-এর version ডাটাবেজ সার্ভারের সমান বা নতুন হতে হবে:

```
sudo apt install postgresql-client tar
pg_dump --version
```

তালার চাবি একবার বানান, তারপর `.env` ফাইলে বসান:

```
php -r "echo 'base64:'.base64_encode(random_bytes(32)), PHP_EOL;"
```

```
HISAB_BACKUP=true
HISAB_BACKUP_KEY=base64:উপরের-কমান্ড-যা-দেখাবে
HISAB_BACKUP_DISK=backup_mount
HISAB_BACKUP_MOUNT=/mnt/backup
HISAB_RESTORE_TEST=true
```

`/mnt/backup` হলো অন্য মেশিনের বা অন্য ডিস্কের mount করা ফোল্ডার। একই ডিস্কের ফোল্ডার দিলে সফটওয়্যার সেটাকে দ্বিতীয় জায়গা মানে না।

মাসিক রিস্টোর পরীক্ষা নিজে একটা নতুন ডাটাবেজ বানায় আর মুছে ফেলে। তার জন্য ডাটাবেজের ব্যবহারকারীকে একবার অধিকার দিন (`hisabdali` জায়গায় `.env`-এর `DB_USERNAME`):

```
sudo -u postgres psql -c "ALTER ROLE hisabdali CREATEDB;"
```

cron-এ এই এক লাইন থাকতে হবে, ওয়েবসাইট যে ব্যবহারকারীর নামে চলে তার cron-এ (সাধারণত `www-data`):

```
sudo crontab -u www-data -e
* * * * * cd /var/www/hisabdali/HisabDaliApplication && php artisan schedule:run >> /dev/null 2>&1
```

`.env` বদলানোর পরে:

```
php artisan config:cache
```

## ৩. ঠিকমতো হচ্ছে কি না দেখা

```
sudo -u www-data php artisan hisab:backup
sudo -u www-data php artisan hisab:backup-restore-test
```

প্রথমটা এখনই একটা ব্যাকআপ নেয়। দ্বিতীয়টা সবচেয়ে নতুন ব্যাকআপ আলাদা একটা ডাটাবেজে ফিরিয়ে মিলিয়ে দেখে, তারপর সেই ডাটাবেজ মুছে ফেলে। আসল ডাটাবেজে কিছু বদলায় না। দুটোর ফলই অ্যাডমিনের ব্যাকআপ পাতায় ওঠে।

## ৪. ফাইলগুলো কোথায়, কোনটা কী

এই সার্ভারে `storage/app/backups` ফোল্ডারে (বা `HISAB_BACKUP_DIR`-এ), আর দ্বিতীয় জায়গায় `hisabdali-backup` ফোল্ডারে।

| নাম | ভেতরে কী |
|---|---|
| `base-তারিখ-সময়.dump.enc` | পুরো ডাটাবেজ |
| `files-তারিখ-সময়.tar.enc` | আপলোড করা ছবি ও কাগজ |

`.enc` মানে তালা দেওয়া। ফাইলের কপি সপ্তাহে একবার পুরোটা হয়, অন্য রাতে শুধু পুরো কপির পরে নতুন বা বদলানো ফাইলগুলো। তাই ফেরাতে দুটো ফাইল লাগে: শেষ পুরো কপি, আর সবচেয়ে নতুন ছোট কপি। অ্যাডমিনের ব্যাকআপ পাতায় ছোট কপির পাতায় লেখা থাকে কোন পুরো কপি লাগবে। পাতা না খুললে আকার দেখুন: পুরো কপি অনেক বড়, আর সাত দিনের মধ্যে একটা থাকে।

## ৫. নতুন সার্ভারে আসল ফেরানো

আগে ঠিক করুন কোন দিনের ব্যাকআপ ফেরাবেন। শেষ ব্যাকআপের পরে যা লেখা হয়েছে, তা ফিরবে না।

**ধাপ ১।** নতুন সার্ভারে PHP, PostgreSQL (আগের সমান বা নতুন version), nginx আর কোড বসান। কাগজ থেকে `.env` লিখুন, পুরোনো key-গুলোসহ। নতুন `APP_KEY` বানাবেন না। নতুন সার্ভারের সামনে প্রক্সি, লোড ব্যালান্সার বা Cloudflare থাকলে তার ঠিকানা `HISAB_TRUSTED_PROXIES`-এ লিখুন; না থাকলে খালি রাখুন। `SESSION_ENCRYPT=true` থাকবে। তারপর:

```
cd /var/www/hisabdali/HisabDaliApplication
composer install --no-dev
npm ci && npm run build
```

**ধাপ ২।** খালি ডাটাবেজ বানান:

```
sudo -u postgres createuser --pwprompt hisabdali
sudo -u postgres createdb --owner=hisabdali --template=template0 --encoding=UTF8 hisabdali
```

**ধাপ ৩।** ব্যাকআপের ফাইলগুলো `/root/restore` ফোল্ডারে আনুন, তালা খুলুন (`.enc` না থাকলে এই ধাপ লাগবে না):

```
php artisan hisab:backup-open /root/restore/base-2027-03-02-0110.dump.enc /root/restore/base.dump
php artisan hisab:backup-open /root/restore/files-2027-02-28-0110.tar.enc /root/restore/files-full.tar
php artisan hisab:backup-open /root/restore/files-2027-03-02-0110.tar.enc /root/restore/files-new.tar
```

**ধাপ ৪।** ডাটাবেজ ফেরান। এই কমান্ড শুধু খালি ডাটাবেজে চালাবেন:

```
pg_restore --no-owner --no-privileges --exit-on-error --host=127.0.0.1 --username=hisabdali --dbname=hisabdali /root/restore/base.dump
```

**ধাপ ৫।** ফাইল ফেরান, আগে পুরো কপি, তার উপরে ছোট কপি:

```
tar --extract --file=/root/restore/files-full.tar --directory=storage/app
tar --extract --file=/root/restore/files-new.tar --directory=storage/app
rm storage/app/hisab-files.txt
```

`hisab-files.txt`-এ সেই রাতের সব ফাইলের নাম থাকে, মিলিয়ে দেখার জন্য। পুরো কপির পরে মুছে ফেলা কোনো ফাইল ফিরে আসতে পারে।

**ধাপ ৬।** সফটওয়্যার তৈরি করুন আর দেখুন:

```
php artisan down
php artisan storage:link
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
sudo chown -R www-data:www-data storage bootstrap/cache
php artisan up
```

`chown` লাইনটা বাদ দেবেন না। না হলে ওয়েবসাইট ছবি রাখতে বা লিখতে পারবে না, পাতা খুলতে গিয়ে ভুল দেখাবে।

সবাইকে আবার সাইন-ইন করতে হবে, কারণ সাইন-ইনের তালিকা ব্যাকআপে রাখা হয় না।

**ধাপ ৭।** মানুষকে খোলার আগে নিজে দেখুন: অ্যাডমিনে সাইন-ইন হয়, একটা ব্যবসার খাতা আর রেওয়ামিল খোলে, একটা কাগজের ছবি খোলে, SMS আর পেমেন্ট গেটওয়ে পাতায় ভুল নেই। তারপর cron বসান (উপরের ২ নম্বর) আর একটা নতুন ব্যাকআপ নিন।

**ধাপ ৮।** খোলা ফাইলগুলো মুছুন, এতে মানুষের আসল তথ্য আছে:

```
rm -r /root/restore
```

অ্যাডমিনের রিস্টোর পরীক্ষার পাতায় "ড্রিল লিখুন" থেকে কখন শুরু, কখন চালু হলো তা লিখে রাখুন।

## ৬. কী ফিরবে না

- শেষ রাতের ব্যাকআপের পরে লেখা এন্ট্রি, অর্ডার আর ছবি। দিনে একবার ব্যাকআপ হয়, তাই সবচেয়ে খারাপ হলে এক দিনের কাজ যায়। ১৫ মিনিটের বেশি যেন না যায়, তার জন্য হোস্টিংয়ের PostgreSQL-এর continuous archiving (WAL, point-in-time recovery) চালু করতে হবে; এই সফটওয়্যার সেটা নিজে করে না।
- ব্যাকআপের সময় যে SMS অপেক্ষায় ছিল, cron চালু হলে তার কিছু দ্বিতীয়বার যেতে পারে।
- ফেরানোর পরে ব্যাকআপের পরে হওয়া পেমেন্ট গেটওয়ের পাতার সাথে হাতে মিলিয়ে নিন।
- ব্যাকআপের পরে যিনি অ্যাকাউন্ট মুছেছেন, তাঁর তথ্য ফিরে আসে। ওই দিনগুলোর মোছার অনুরোধ আবার চালাতে হবে।
