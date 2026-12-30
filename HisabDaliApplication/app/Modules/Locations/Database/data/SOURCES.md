# Where the place names come from (batch 50, 30 December 2026)

| File | Rows | Taken from | Goes back to | Licence |
|---|---|---|---|---|
| upazilas.csv | 503 upazilas, 13 city corporations | the list this app had (nuhil/bangladesh-geocode, 495 upazilas and 12 city corporations, spellings kept), and from npm package `bangladesh-geo` 0.8.0 (29 Dec 2026) the eight upazilas of 2026 and বগুড়া সিটি কর্পোরেশন | National Portal, bangladesh.gov.bd/views/upazila-list, December 2026; মাতামুহুরী from its gazette | MIT |
| upazilas.csv: `geo_code`, `lat`, `lng` | 495 upazilas | npm package `@bangladeshi/bangladesh-address` 3.2.0 (13 Dec 2026), file bd-geo.json | Bangladesh Bureau of Statistics (BBS), published by UN OCHA on HDX as "Bangladesh - Subnational Administrative Boundaries (COD-AB)" | CC BY-IGO: name BBS and OCHA where the codes or points are passed on |
| metro_thanas.csv | 110 thanas of 8 metropolitan police forces | npm package `bangladesh-geo` 0.8.0 | Bangladesh Police, police.gov.bd | MIT |
| unions.csv | 4,567 unions | npm package `bangladesh-geo` 0.8.0 | National Portal, bangladesh.gov.bd/views/union-list, December 2026 | MIT |

What was checked:
- all 495 upazilas of the older list are in the newer one; it has eight more;
- the thanas of Dhaka, Chattogram, Khulna, Sylhet and Barishal against the list on the site of Bangladesh Police (page of 13 October 2026). খুলনা সদর is written as the police write it (the package has কোতোয়ালী). Rajshahi, Gazipur and Rangpur were not on that page or were older there;
- 4,497 of the 4,567 unions are also in a second open list (npm `bd-geo-info` 5.3.3); the portal's own page counts 4,568 unions;
- the unions of ফটিকছড়ি উত্তর, দক্ষিণ গফরগাঁও, বাঙ্গরা and চন্দ্রগঞ্জ against newspaper reports of their gazettes.

What is not here, because no official or openly licensed list with Bangla names could be reached:
- villages and mahallas (the full list is in the BBS census of 2022);
- pourashavas with their upazila, wards, and which ward is in which metropolitan thana;
- geo codes of the unions, of the eight new upazilas and of the city corporations.
Spellings are the portal's own, also where they look odd (for example সুনদরপুর in ফটিকছড়ি); an admin can mend one at /admin/locations.

## MIT licence of bangladesh-geo

Copyright (c) 2026 Arcyn Tech. The licence of nuhil/bangladesh-geocode and of @bangladeshi/bangladesh-address is the same, each with its own authors.

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
SOFTWARE.
