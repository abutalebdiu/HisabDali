# হিসাবডালি (HisabDali)

An all-in-one income, expense and management platform for people and businesses in Bangladesh, by Softech Bangladesh.

| Folder | What it holds |
|---|---|
| [`HisabDaliApplication/`](HisabDaliApplication/) | The Laravel 13 backend and web app. See its [README](HisabDaliApplication/README.md) to run it. |
| [`Plan/`](Plan/) | Planning documents, mostly in Bangla. |

## Planning documents

- [Decision questions](Plan/05_Decision_Questions.md): the open decisions to settle before building.
- [Project Plan v4](Plan/02_Project_Plan_v4.md): vision, releases, business flows, stack and milestones.
- [Modules and sub-modules](Plan/01_Modules_SubModules.md): every module (M01–M78) with its release and milestone.
- [Requirement audit](Plan/00_Audit_Report.md): legal, business and technical issues found in the earlier plan.
- [SRS for Release 1](Plan/srs/): detailed requirements, in 12 parts.
- [Architecture page](Plan/architecture/index.html): data model and flow diagrams.
- [ClickUp tasks](Plan/03_ClickUp_Tasks.csv): task import (still the v3 task list, covering M01–M30).

## Stack

Laravel 13 (PHP 8.4+), PostgreSQL 18, Inertia + Vue 3 for the web, Filament for admin, and Flutter for the mobile app (Plan v4 §7). Only the Laravel base is set up so far.
