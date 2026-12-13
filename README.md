# হিসাবডালি (HisabDali)

An all-in-one income, expense and management platform for people and businesses in Bangladesh, by Softech Bangladesh.

| Folder | What it holds |
|---|---|
| [`HisabDaliApplication/`](HisabDaliApplication/) | The Laravel 13 backend and web app. See its [README](HisabDaliApplication/README.md) to run it. |
| [`Plan/`](Plan/) | Planning documents, mostly in Bangla. |

## Planning documents

- [Decision questions](Plan/05_Decision_Questions.md): the open decisions to settle before building.
- [Project Plan v4](Plan/02_Project_Plan_v4.md): vision, releases, business flows, stack and milestones.
- [Modules and sub-modules](Plan/01_Modules_SubModules.md): every module (M01–M85, including M79 HR and Payroll, M80 personal ads, M81 service booking and M82–M85 for restaurant, pharmacy, garage and fish farm) with its release and milestone.
- [Business type × module × menu matrix](Plan/06_Business_Module_Menu_Matrix.md): presets for each business type, sidebar menus per module and the feature activation rules.
- [Classifieds plan](Plan/07_Classifieds_Plan.md): personal ads (M80), research and the owner's decisions.
- [Marketplace and service booking plan](Plan/08_Marketplace_and_Service_Booking_Plan.md): how the shop, ads and service booking (M81) fit together.
- [Requirement audit](Plan/00_Audit_Report.md): legal, business and technical issues found in the earlier plan.
- [SRS for Release 1](Plan/srs/): detailed requirements, in 13 parts for Release 1, plus Part 8 for personal ads and service booking (R2, R3).
- [Architecture page](Plan/architecture/index.html): data model and flow diagrams.
- [ClickUp tasks](Plan/03_ClickUp_Tasks.csv): task import (still the v3 task list, covering M01–M30).

## Stack

Laravel 13 (PHP 8.4+) with Blade for the web panel, storefront and admin, PostgreSQL 18, and Flutter for the mobile app (Plan v4 §7, decided 13 December 2026). So far the app has the public website and shop screens with sample data (MS1a), the site, panel and admin folder structure, a CRUD generator, units and the admin shop settings.
