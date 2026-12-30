<?php

namespace App\Support\Site;

/**
 * Upazilas and city corporations of each district (M03.02), so a person
 * picks the upazila from a list after the district instead of typing it.
 * Since batch 50 the answers come out of the place tables (PlaceNames, kept
 * in the cache): what the import (M03.05) or an admin (M03.09) changes shows
 * here at once, metropolitan thanas never do. The list below (495 upazilas of
 * the open bangladesh-geocode list, MIT licence, Nuhil Mehdy, and 12 city
 * corporations) is what a district without rows falls back to.
 */
class Upazilas
{
    /**
     * The first list, for a district without rows in the table and for tests
     * and installs without a database. Not kept up to date: names change in
     * the tables. District key => [Bangla, English].
     */
    public const SAMPLE = [
        'bagerhat' => [['বাগেরহাট সদর', 'Bagerhat Sadar'], ['চিতলমারী', 'Chitalmari'], ['ফকিরহাট', 'Fakirhat'], ['কচুয়া', 'Kachua'], ['মোল্লাহাট', 'Mollahat'], ['মোংলা', 'Mongla'], ['মোড়েলগঞ্জ', 'Morelganj'], ['রামপাল', 'Rampal'], ['শরণখোলা', 'Sharankhola']],
        'bandarban' => [['আলীকদম', 'Alikadam'], ['বান্দরবান সদর', 'Bandarban Sadar'], ['লামা', 'Lama'], ['নাইক্ষ্যংছড়ি', 'Naikkhongchhari'], ['রোয়াংছড়ি', 'Rowangchhari'], ['রুমা', 'Ruma'], ['থানচি', 'Thanchi']],
        'barguna' => [['আমতলী', 'Amtali'], ['বামনা', 'Bamna'], ['বরগুনা সদর', 'Barguna Sadar'], ['বেতাগী', 'Betagi'], ['পাথরঘাটা', 'Patharghata'], ['তালতলি', 'Taltali']],
        'barishal' => [['বরিশাল সিটি কর্পোরেশন', 'Barishal City Corporation'], ['আগৈলঝাড়া', 'Agailjhara'], ['বাবুগঞ্জ', 'Babuganj'], ['বাকেরগঞ্জ', 'Bakerganj'], ['বানারীপাড়া', 'Banaripara'], ['বরিশাল সদর', 'Barishal Sadar (Kotwali)'], ['গৌরনদী', 'Gaurnadi'], ['হিজলা', 'Hijla'], ['মেহেন্দিগঞ্জ', 'Mehendiganj'], ['মুলাদী', 'Muladi'], ['উজিরপুর', 'Ujirpur']],
        'bhola' => [['ভোলা সদর', 'Bhola Sadar'], ['বোরহান উদ্দিন', 'Borhanuddin'], ['চরফ্যাশন', 'Charfasson'], ['দৌলতখান', 'Daulatkhan'], ['লালমোহন', 'Lalmohan'], ['মনপুরা', 'Monpura'], ['তজুমদ্দিন', 'Tazumuddin']],
        'bogura' => [['আদমদিঘি', 'Adamdighi'], ['বগুড়া সদর', 'Bogura Sadar'], ['ধুনট', 'Dhunat'], ['দুপচাচিঁয়া', 'Dupchachia'], ['গাবতলী', 'Gabtali'], ['কাহালু', 'Kahaloo'], ['নন্দিগ্রাম', 'Nandigram'], ['সারিয়াকান্দি', 'Sariakandi'], ['শাজাহানপুর', 'Shajahanpur'], ['শেরপুর', 'Sherpur'], ['শিবগঞ্জ', 'Shibganj'], ['সোনাতলা', 'Sonatala']],
        'brahmanbaria' => [['আখাউড়া', 'Akhaura'], ['আশুগঞ্জ', 'Ashuganj'], ['বাঞ্ছারামপুর', 'Banchharampur'], ['বিজয়নগর', 'Bijoynagar'], ['ব্রাহ্মণবাড়িয়া সদর', 'Brahmanbaria Sadar'], ['কসবা', 'Kasba'], ['নবীনগর', 'Nabinagar'], ['নাসিরনগর', 'Nasirnagar'], ['সরাইল', 'Sarail']],
        'chandpur' => [['চাঁদপুর সদর', 'Chandpur Sadar'], ['ফরিদগঞ্জ', 'Faridganj'], ['হাইমচর', 'Haimchar'], ['হাজীগঞ্জ', 'Hajiganj'], ['কচুয়া', 'Kachua'], ['মতলব দক্ষিণ', 'Matlab Dakkhin'], ['মতলব উত্তর', 'Matlab Uttar'], ['শাহরাস্তি', 'Shahrasti']],
        'chapainawabganj' => [['ভোলাহাট', 'Bholahat'], ['চাঁপাইনবাবগঞ্জ সদর', 'Chapainawabganj Sadar'], ['গোমস্তাপুর', 'Gomastapur'], ['নাচোল', 'Nachole'], ['শিবগঞ্জ', 'Shibganj']],
        'chattogram' => [['চট্টগ্রাম সিটি কর্পোরেশন', 'Chattogram City Corporation'], ['আনোয়ারা', 'Anwara'], ['বাঁশখালী', 'Banshkhali'], ['বোয়ালখালী', 'Boalkhali'], ['চন্দনাইশ', 'Chandanaish'], ['ফটিকছড়ি', 'Fatikchhari'], ['হাটহাজারী', 'Hathazari'], ['কর্ণফুলী', 'Karnaphuli'], ['লোহাগাড়া', 'Lohagara'], ['মীরসরাই', 'Mirsarai'], ['পটিয়া', 'Patiya'], ['রাঙ্গুনিয়া', 'Rangunia'], ['রাউজান', 'Raozan'], ['সন্দ্বীপ', 'Sandwip'], ['সাতকানিয়া', 'Satkania'], ['সীতাকুন্ড', 'Sitakunda']],
        'chuadanga' => [['আলমডাঙ্গা', 'Alamdanga'], ['চুয়াডাঙ্গা সদর', 'Chuadanga Sadar'], ['দামুড়হুদা', 'Damurhuda'], ['জীবননগর', 'Jibannagar']],
        'coxsbazar' => [['চকরিয়া', 'Chakaria'], ['কক্সবাজার সদর', 'Coxs Bazar Sadar'], ['ঈদগাঁও', 'Eidgaon'], ['কুতুবদিয়া', 'Kutubdia'], ['মহেশখালী', 'Maheshkhali'], ['পেকুয়া', 'Pekua'], ['রামু', 'Ramu'], ['টেকনাফ', 'Teknaf'], ['উখিয়া', 'Ukhia']],
        'cumilla' => [['কুমিল্লা সিটি কর্পোরেশন', 'Cumilla City Corporation'], ['কুমিল্লা আদর্শ সদর', 'Adarsha Sadar'], ['বরুড়া', 'Barura'], ['ব্রাহ্মণপাড়া', 'Brahmanpara'], ['বুড়িচং', 'Burichang'], ['চান্দিনা', 'Chandina'], ['চৌদ্দগ্রাম', 'Chauddagram'], ['দাউদকান্দি', 'Daudkandi'], ['দেবিদ্বার', 'Debidwar'], ['হোমনা', 'Homna'], ['লাকসাম', 'Laksam'], ['লালমাই', 'Lalmai'], ['মনোহরগঞ্জ', 'Manoharganj'], ['মেঘনা', 'Meghna'], ['মুরাদনগর', 'Muradnagar'], ['নাঙ্গলকোট', 'Nangalkot'], ['সদর দক্ষিণ', 'Sadar Dakkhin'], ['তিতাস', 'Titas']],
        'dhaka' => [['ঢাকা উত্তর সিটি কর্পোরেশন', 'Dhaka North City Corporation'], ['ঢাকা দক্ষিণ সিটি কর্পোরেশন', 'Dhaka South City Corporation'], ['ধামরাই', 'Dhamrai'], ['দোহার', 'Dohar'], ['কেরাণীগঞ্জ', 'Keraniganj'], ['নবাবগঞ্জ', 'Nawabganj'], ['সাভার', 'Savar']],
        'dinajpur' => [['বিরামপুর', 'Birampur'], ['বীরগঞ্জ', 'Birganj'], ['বিরল', 'Birol'], ['বোচাগঞ্জ', 'Bochaganj'], ['চিরিরবন্দর', 'Chirirbandar'], ['দিনাজপুর সদর', 'Dinajpur Sadar'], ['ফুলবাড়ী', 'Fulbari'], ['ঘোড়াঘাট', 'Ghoraghat'], ['হাকিমপুর', 'Hakimpur'], ['কাহারোল', 'Kaharole'], ['খানসামা', 'Khansama'], ['নবাবগঞ্জ', 'Nababganj'], ['পার্বতীপুর', 'Parbatipur']],
        'faridpur' => [['আলফাডাঙ্গা', 'Alfadanga'], ['ভাঙ্গা', 'Bhanga'], ['বোয়ালমারী', 'Boalmari'], ['চরভদ্রাসন', 'Char Bhadrasan'], ['ফরিদপুর সদর', 'Faridpur Sadar'], ['মধুখালী', 'Madhukhali'], ['নগরকান্দা', 'Nagarkanda'], ['সদরপুর', 'Sadarpur'], ['সালথা', 'Saltha']],
        'feni' => [['ছাগলনাইয়া', 'Chhagalnaiya'], ['দাগনভূঞা', 'Daganbhuiyan'], ['ফেনী সদর', 'Feni Sadar'], ['ফুলগাজী', 'Fulgazi'], ['পরশুরাম', 'Parashuram'], ['সোনাগাজী', 'Sonagazi']],
        'gaibandha' => [['ফুলছড়ি', 'Fulchhari'], ['গাইবান্ধা সদর', 'Gaibandha Sadar'], ['গোবিন্দগঞ্জ', 'Gobindaganj'], ['পলাশবাড়ী', 'Palashbari'], ['সাদুল্লাপুর', 'Sadullapur'], ['সাঘাটা', 'Saghata'], ['সুন্দরগঞ্জ', 'Sundarganj']],
        'gazipur' => [['গাজীপুর সিটি কর্পোরেশন', 'Gazipur City Corporation'], ['গাজীপুর সদর', 'Gazipur Sadar'], ['কালিয়াকৈর', 'Kaliakair'], ['কালীগঞ্জ', 'Kaliganj'], ['কাপাসিয়া', 'Kapasia'], ['শ্রীপুর', 'Sreepur']],
        'gopalganj' => [['গোপালগঞ্জ সদর', 'Gopalganj Sadar'], ['কাশিয়ানী', 'Kashiani'], ['কোটালীপাড়া', 'Kotalipara'], ['মুকসুদপুর', 'Muksudpur'], ['টুংগীপাড়া', 'Tungipara']],
        'habiganj' => [['আজমিরীগঞ্জ', 'Ajmiriganj'], ['বাহুবল', 'Bahubal'], ['বানিয়াচং', 'Baniachong'], ['চুনারুঘাট', 'Chunarughat'], ['হবিগঞ্জ সদর', 'Habiganj Sadar'], ['লাখাই', 'Lakhai'], ['মাধবপুর', 'Madhabpur'], ['নবীগঞ্জ', 'Nabiganj'], ['শায়েস্তাগঞ্জ', 'Shayestaganj']],
        'jamalpur' => [['বকশীগঞ্জ', 'Bakshiganj'], ['দেওয়ানগঞ্জ', 'Dewanganj'], ['ইসলামপুর', 'Islampur'], ['জামালপুর সদর', 'Jamalpur Sadar'], ['মাদারগঞ্জ', 'Madarganj'], ['মেলান্দহ', 'Melandaha'], ['সরিষাবাড়ী', 'Sarishabari']],
        'jashore' => [['অভয়নগর', 'Abhaynagar'], ['বাঘারপাড়া', 'Bagharpara'], ['চৌগাছা', 'Chaugachha'], ['যশোর সদর', 'Jashore Sadar'], ['ঝিকরগাছা', 'Jhikargachha'], ['কেশবপুর', 'Keshabpur'], ['মণিরামপুর', 'Manirampur'], ['শার্শা', 'Sharsha']],
        'jhalokati' => [['ঝালকাঠি সদর', 'Jhalokathi Sadar'], ['কাঠালিয়া', 'Kanthalia'], ['নলছিটি', 'Nalchhity'], ['রাজাপুর', 'Rajapur']],
        'jhenaidah' => [['হরিণাকুন্ডু', 'Harinakundu'], ['ঝিনাইদহ সদর', 'Jhenaidah Sadar'], ['কালীগঞ্জ', 'Kaliganj'], ['কোটচাঁদপুর', 'Kotchandpur'], ['মহেশপুর', 'Maheshpur'], ['শৈলকুপা', 'Shailkupa']],
        'joypurhat' => [['আক্কেলপুর', 'Akkelpur'], ['জয়পুরহাট সদর', 'Joypurhat Sadar'], ['কালাই', 'Kalai'], ['ক্ষেতলাল', 'Khetlal'], ['পাঁচবিবি', 'Panchbibi']],
        'khagrachhari' => [['দিঘীনালা', 'Dighinala'], ['গুইমারা', 'Guimara'], ['খাগড়াছড়ি সদর', 'Khagrachhari Sadar'], ['লক্ষীছড়ি', 'Lakkhichhari'], ['মহালছড়ি', 'Mahalchhari'], ['মানিকছড়ি', 'Manikchhari'], ['মাটিরাঙ্গা', 'Matiranga'], ['পানছড়ি', 'Panchhari'], ['রামগড়', 'Ramgarh']],
        'khulna' => [['খুলনা সিটি কর্পোরেশন', 'Khulna City Corporation'], ['বটিয়াঘাটা', 'Batiaghata'], ['দাকোপ', 'Dacope'], ['দিঘলিয়া', 'Dighalia'], ['ডুমুরিয়া', 'Dumuria'], ['কয়রা', 'Koyra'], ['পাইকগাছা', 'Paikgachha'], ['ফুলতলা', 'Phultala'], ['রূপসা', 'Rupsa'], ['তেরখাদা', 'Terokhada']],
        'kishoreganj' => [['অষ্টগ্রাম', 'Austagram'], ['বাজিতপুর', 'Bajitpur'], ['ভৈরব', 'Bhairab'], ['হোসেনপুর', 'Hossainpur'], ['ইটনা', 'Itna'], ['করিমগঞ্জ', 'Karimganj'], ['কটিয়াদী', 'Katiadi'], ['কিশোরগঞ্জ সদর', 'Kishoreganj Sadar'], ['কুলিয়ারচর', 'Kuliarchar'], ['মিঠামইন', 'Mithamain'], ['নিকলী', 'Nikli'], ['পাকুন্দিয়া', 'Pakundia'], ['তাড়াইল', 'Tarail']],
        'kurigram' => [['ভুরুঙ্গামারী', 'Bhurungamari'], ['চিলমারী', 'Chilmari'], ['কুড়িগ্রাম সদর', 'Kurigram Sadar'], ['নাগেশ্বরী', 'Nageshwari'], ['ফুলবাড়ী', 'Phulbari'], ['রাজারহাট', 'Rajarhat'], ['চর রাজিবপুর', 'Rajibpur'], ['রৌমারী', 'Roumari'], ['উলিপুর', 'Ulipur']],
        'kushtia' => [['ভেড়ামারা', 'Bheramara'], ['দৌলতপুর', 'Daulatpur'], ['খোকসা', 'Khoksa'], ['কুমারখালী', 'Kumarkhali'], ['কুষ্টিয়া সদর', 'Kushtia Sadar'], ['মিরপুর', 'Mirpur']],
        'lakshmipur' => [['কমলনগর', 'Kamalnagar'], ['লক্ষ্মীপুর সদর', 'Lakshmipur Sadar'], ['রায়পুর', 'Raipur'], ['রামগঞ্জ', 'Ramganj'], ['রামগতি', 'Ramgati']],
        'lalmonirhat' => [['আদিতমারী', 'Aditmari'], ['হাতীবান্ধা', 'Hatibandha'], ['কালীগঞ্জ', 'Kaliganj'], ['লালমনিরহাট সদর', 'Lalmonirhat Sadar'], ['পাটগ্রাম', 'Patgram']],
        'madaripur' => [['ডাসার', 'Dasar'], ['কালকিনি', 'Kalkini'], ['মাদারীপুর সদর', 'Madaripur Sadar'], ['রাজৈর', 'Rajoir'], ['শিবচর', 'Shibchar']],
        'magura' => [['মাগুরা সদর', 'Magura Sadar'], ['মহম্মদপুর', 'Mohammadpur'], ['শালিখা', 'Shalikha'], ['শ্রীপুর', 'Sreepur']],
        'manikganj' => [['দৌলতপুর', 'Daulatpur'], ['ঘিওর', 'Ghior'], ['হরিরামপুর', 'Harirampur'], ['মানিকগঞ্জ সদর', 'Manikganj Sadar'], ['সাটুরিয়া', 'Saturia'], ['শিবালয়', 'Shibalay'], ['সিংগাইর', 'Singair']],
        'meherpur' => [['গাংনী', 'Gangni'], ['মেহেরপুর সদর', 'Meherpur Sadar'], ['মুজিবনগর', 'Mujibnagar']],
        'moulvibazar' => [['বড়লেখা', 'Baralekha'], ['জুড়ী', 'Juri'], ['কমলগঞ্জ', 'Kamalganj'], ['কুলাউড়া', 'Kulaura'], ['মৌলভীবাজার সদর', 'Moulvibazar Sadar'], ['রাজনগর', 'Rajnagar'], ['শ্রীমঙ্গল', 'Sreemangal']],
        'munshiganj' => [['গজারিয়া', 'Gazaria'], ['লৌহজং', 'Louhajang'], ['মুন্সিগঞ্জ সদর', 'Munshiganj Sadar'], ['সিরাজদিখান', 'Sirajdikhan'], ['শ্রীনগর', 'Sreenagar'], ['টংগীবাড়ি', 'Tongibari']],
        'mymensingh' => [['ময়মনসিংহ সিটি কর্পোরেশন', 'Mymensingh City Corporation'], ['ভালুকা', 'Bhaluka'], ['ধোবাউড়া', 'Dhobaura'], ['ফুলবাড়ীয়া', 'Fulbaria'], ['ফুলপুর', 'Fulpur'], ['গফরগাঁও', 'Gafargaon'], ['গৌরীপুর', 'Gouripur'], ['হালুয়াঘাট', 'Haluaghat'], ['ঈশ্বরগঞ্জ', 'Ishwarganj'], ['মুক্তাগাছা', 'Muktagachha'], ['ময়মনসিংহ সদর', 'Mymensingh Sadar'], ['নান্দাইল', 'Nandail'], ['তারাকান্দা', 'Tarakanda'], ['ত্রিশাল', 'Trishal']],
        'naogaon' => [['আত্রাই', 'Atrai'], ['বদলগাছী', 'Badalgachhi'], ['ধামইরহাট', 'Dhamoirhat'], ['মহাদেবপুর', 'Mahadebpur'], ['মান্দা', 'Manda'], ['নওগাঁ সদর', 'Naogaon Sadar'], ['নিয়ামতপুর', 'Niamatpur'], ['পত্নিতলা', 'Patnitala'], ['পোরশা', 'Porsha'], ['রাণীনগর', 'Raninagar'], ['সাপাহার', 'Sapahar']],
        'narail' => [['কালিয়া', 'Kalia'], ['লোহাগড়া', 'Lohagara'], ['নড়াইল সদর', 'Narail Sadar']],
        'narayanganj' => [['নারায়ণগঞ্জ সিটি কর্পোরেশন', 'Narayanganj City Corporation'], ['আড়াইহাজার', 'Araihazar'], ['বন্দর', 'Bandar'], ['নারায়নগঞ্জ সদর', 'Narayanganj Sadar'], ['রূপগঞ্জ', 'Rupganj'], ['সোনারগাঁ', 'Sonargaon']],
        'narsingdi' => [['বেলাবো', 'Belabo'], ['মনোহরদী', 'Manohardi'], ['নরসিংদী সদর', 'Narsingdi Sadar'], ['পলাশ', 'Palash'], ['রায়পুরা', 'Raipura'], ['শিবপুর', 'Shibpur']],
        'natore' => [['বাগাতিপাড়া', 'Bagatipara'], ['বড়াইগ্রাম', 'Baraigram'], ['গুরুদাসপুর', 'Gurudaspur'], ['লালপুর', 'Lalpur'], ['নলডাঙ্গা', 'Naldanga'], ['নাটোর সদর', 'Natore Sadar'], ['সিংড়া', 'Singra']],
        'netrokona' => [['আটপাড়া', 'Atpara'], ['বারহাট্টা', 'Barhatta'], ['দুর্গাপুর', 'Durgapur'], ['কলমাকান্দা', 'Kalmakanda'], ['কেন্দুয়া', 'Kendua'], ['খালিয়াজুরী', 'Khaliajuri'], ['মদন', 'Madan'], ['মোহনগঞ্জ', 'Mohanganj'], ['নেত্রকোণা সদর', 'Netrakona Sadar'], ['পূর্বধলা', 'Purbadhala']],
        'nilphamari' => [['ডিমলা', 'Dimla'], ['ডোমার', 'Domar'], ['জলঢাকা', 'Jaldhaka'], ['কিশোরগঞ্জ', 'Kishoreganj'], ['নীলফামারী সদর', 'Nilphamari Sadar'], ['সৈয়দপুর', 'Saidpur']],
        'noakhali' => [['বেগমগঞ্জ', 'Begumganj'], ['চাটখিল', 'Chatkhil'], ['কোম্পানীগঞ্জ', 'Companiganj'], ['হাতিয়া', 'Hatiya'], ['কবিরহাট', 'Kabirhat'], ['নোয়াখালী সদর', 'Noakhali Sadar'], ['সেনবাগ', 'Senbag'], ['সোনাইমুড়ী', 'Sonaimuri'], ['সুবর্ণচর', 'Subarnachar']],
        'pabna' => [['আটঘরিয়া', 'Atgharia'], ['বেড়া', 'Bera'], ['ভাঙ্গুড়া', 'Bhangura'], ['চাটমোহর', 'Chatmohar'], ['ফরিদপুর', 'Faridpur'], ['ঈশ্বরদী', 'Ishwardi'], ['পাবনা সদর', 'Pabna Sadar'], ['সাঁথিয়া', 'Santhia'], ['সুজানগর', 'Sujanagar']],
        'panchagarh' => [['আটোয়ারী', 'Atowari'], ['বোদা', 'Boda'], ['দেবীগঞ্জ', 'Debiganj'], ['পঞ্চগড় সদর', 'Panchagarh Sadar'], ['তেতুলিয়া', 'Tentulia']],
        'patuakhali' => [['বাউফল', 'Bauphal'], ['দশমিনা', 'Dashmina'], ['দুমকি', 'Dumki'], ['গলাচিপা', 'Galachipa'], ['কলাপাড়া', 'Kalapara'], ['মির্জাগঞ্জ', 'Mirzaganj'], ['পটুয়াখালী সদর', 'Patuakhali Sadar'], ['রাঙ্গাবালী', 'Rangabali']],
        'pirojpur' => [['ভান্ডারিয়া', 'Bhandaria'], ['ইন্দুরকানী', 'Indurkani'], ['কাউখালী', 'Kawkhali'], ['মঠবাড়ীয়া', 'Mathbaria'], ['নাজিরপুর', 'Nazirpur'], ['নেছারাবাদ', 'Nesarabad (Swarupkathi)'], ['পিরোজপুর সদর', 'Pirojpur Sadar']],
        'rajbari' => [['বালিয়াকান্দি', 'Baliakandi'], ['গোয়ালন্দ', 'Goalanda'], ['কালুখালী', 'Kalukhali'], ['পাংশা', 'Pangsha'], ['রাজবাড়ী সদর', 'Rajbari Sadar']],
        'rajshahi' => [['রাজশাহী সিটি কর্পোরেশন', 'Rajshahi City Corporation'], ['বাঘা', 'Bagha'], ['বাগমারা', 'Bagmara'], ['চারঘাট', 'Charghat'], ['দুর্গাপুর', 'Durgapur'], ['গোদাগাড়ী', 'Godagari'], ['মোহনপুর', 'Mohanpur'], ['পবা', 'Paba'], ['পুঠিয়া', 'Puthia'], ['তানোর', 'Tanore']],
        'rangamati' => [['বাঘাইছড়ি', 'Baghaichhari'], ['বরকল', 'Barkal'], ['বিলাইছড়ি', 'Belaichhari'], ['জুরাছড়ি', 'Jurachhari'], ['কাপ্তাই', 'Kaptai'], ['কাউখালী', 'Kawkhali'], ['লংগদু', 'Langadu'], ['নানিয়ারচর', 'Naniarchar'], ['রাজস্থলী', 'Rajasthali'], ['রাঙ্গামাটি সদর', 'Rangamati Sadar']],
        'rangpur' => [['রংপুর সিটি কর্পোরেশন', 'Rangpur City Corporation'], ['বদরগঞ্জ', 'Badarganj'], ['গংগাচড়া', 'Gangachara'], ['কাউনিয়া', 'Kaunia'], ['মিঠাপুকুর', 'Mithapukur'], ['পীরগাছা', 'Pirgachha'], ['পীরগঞ্জ', 'Pirganj'], ['রংপুর সদর', 'Rangpur Sadar'], ['তারাগঞ্জ', 'Taraganj']],
        'satkhira' => [['আশাশুনি', 'Ashashuni'], ['দেবহাটা', 'Debhata'], ['কলারোয়া', 'Kalaroa'], ['কালিগঞ্জ', 'Kaliganj'], ['সাতক্ষীরা সদর', 'Satkhira Sadar'], ['শ্যামনগর', 'Shyamnagar'], ['তালা', 'Tala']],
        'shariatpur' => [['ভেদরগঞ্জ', 'Bhedarganj'], ['ডামুড্যা', 'Damudya'], ['গোসাইরহাট', 'Gosairhat'], ['নড়িয়া', 'Naria'], ['শরিয়তপুর সদর', 'Shariatpur Sadar'], ['জাজিরা', 'Zajira']],
        'sherpur' => [['ঝিনাইগাতী', 'Jhenaigati'], ['নকলা', 'Nakla'], ['নালিতাবাড়ী', 'Nalitabari'], ['শেরপুর সদর', 'Sherpur Sadar'], ['শ্রীবরদী', 'Sreebardi']],
        'sirajganj' => [['বেলকুচি', 'Belkuchi'], ['চৌহালি', 'Chouhali'], ['কামারখন্দ', 'Kamarkhanda'], ['কাজীপুর', 'Kazipur'], ['রায়গঞ্জ', 'Rayganj'], ['শাহজাদপুর', 'Shahjadpur'], ['সিরাজগঞ্জ সদর', 'Sirajganj Sadar'], ['তাড়াশ', 'Tarash'], ['উল্লাপাড়া', 'Ullapara']],
        'sunamganj' => [['বিশ্বম্ভরপুর', 'Bishwambharpur'], ['ছাতক', 'Chhatak'], ['দিরাই', 'Derai'], ['ধর্মপাশা', 'Dharmapasha'], ['দোয়ারাবাজার', 'Dowarabazar'], ['জগন্নাথপুর', 'Jagannathpur'], ['জামালগঞ্জ', 'Jamalganj'], ['মধ্যনগর', 'Madhyanagar'], ['শাল্লা', 'Shalla'], ['শান্তিগঞ্জ', 'Shantiganj'], ['সুনামগঞ্জ সদর', 'Sunamganj Sadar'], ['তাহিরপুর', 'Tahirpur']],
        'sylhet' => [['সিলেট সিটি কর্পোরেশন', 'Sylhet City Corporation'], ['বালাগঞ্জ', 'Balaganj'], ['বিয়ানীবাজার', 'Beanibazar'], ['বিশ্বনাথ', 'Bishwanath'], ['কোম্পানীগঞ্জ', 'Companiganj'], ['দক্ষিণ সুরমা', 'Dakkhin Surma'], ['ফেঞ্চুগঞ্জ', 'Fenchuganj'], ['গোলাপগঞ্জ', 'Golapganj'], ['গোয়াইনঘাট', 'Gowainghat'], ['জৈন্তাপুর', 'Jaintapur'], ['কানাইঘাট', 'Kanaighat'], ['ওসমানী নগর', 'Osmaninagar'], ['সিলেট সদর', 'Sylhet Sadar'], ['জকিগঞ্জ', 'Zakiganj']],
        'tangail' => [['বাসাইল', 'Basail'], ['ভুয়াপুর', 'Bhuanpur'], ['দেলদুয়ার', 'Delduar'], ['ধনবাড়ী', 'Dhanbari'], ['ঘাটাইল', 'Ghatail'], ['গোপালপুর', 'Gopalpur'], ['কালিহাতী', 'Kalihati'], ['মধুপুর', 'Madhupur'], ['মির্জাপুর', 'Mirzapur'], ['নাগরপুর', 'Nagarpur'], ['সখিপুর', 'Sakhipur'], ['টাঙ্গাইল সদর', 'Tangail Sadar']],
        'thakurgaon' => [['বালিয়াডাঙ্গী', 'Baliadangi'], ['হরিপুর', 'Haripur'], ['পীরগঞ্জ', 'Pirganj'], ['রাণীশংকৈল', 'Ranishankail'], ['ঠাকুরগাঁও সদর', 'Thakurgaon Sadar']],
    ];

    /** @return array<string, list<array{0: string, 1: string}>> district key => [Bangla, English] */
    public static function all(): array
    {
        return array_map(fn (array $list) => $list['rows'], PlaceNames::districts());
    }

    /** @return list<array{0: string, 1: string}> city corporations first, then by English name */
    public static function of(?string $district): array
    {
        return PlaceNames::upazilas($district)['rows'];
    }

    /** Bangla names are what is stored, so "same upazila" checks keep working. */
    public static function names(?string $district): array
    {
        return array_column(self::of($district), 0);
    }

    /** On the list today, under its present name or a former one. */
    public static function valid(?string $district, ?string $upazila): bool
    {
        return PlaceNames::position(PlaceNames::upazilas($district), $upazila) !== null;
    }

    /** The Bangla name of today of a stored name; a name that is on no list comes back as it is. */
    public static function current(?string $district, ?string $upazila): string
    {
        $list = PlaceNames::upazilas($district);
        $i = PlaceNames::position($list, $upazila);

        return $i === null ? (string) $upazila : $list['rows'][$i][0];
    }

    /**
     * Every way an upazila is written in stored records, for a query: today's name, its former names and the one asked for
     * (batch 50). A name that is on no list comes back alone.
     *
     * @return list<string>
     */
    public static function spellings(?string $district, ?string $upazila): array
    {
        return PlaceNames::spellings(PlaceNames::upazilas($district), (string) $upazila);
    }

    /** Validation rule: the upazila must be on the chosen district's list. */
    public static function rule(mixed $district): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($district): void {
            if (! self::valid(is_string($district) ? $district : null, is_string($value) ? $value : null)) {
                $fail(__('location.upazila_invalid'));
            }
        };
    }

    /** The name to show in the current language: today's name, or the old one of a place that is no longer in use. */
    public static function label(?string $district, ?string $upazila): string
    {
        $list = PlaceNames::upazilas($district);
        $i = PlaceNames::position($list, $upazila);
        $en = app()->getLocale() === 'en';

        if ($i !== null) {
            return $list['rows'][$i][$en ? 1 : 0];
        }

        return $en ? ($list['gone'][$upazila] ?? (string) $upazila) : (string) $upazila;
    }
}
