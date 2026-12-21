# OpenEduManager

**OpenEduManager** is an open-source school administration platform for secondary schools. It combines a Laravel 13 backend with a React interface built through Vite. It is designed for school leaders and staff to manage learners and everyday academic operations in one place.

**Principal creator and project lead: Kevin Hakizimana.**

## Included modules

- Initial setup for one school and its first director account.
- Role-based staff accounts for director, bursar, boarding director, supervisor, and teacher.
- Student admissions, class membership, guardian contacts, and boarding status.
- Class and course setup, with course assignments to teachers.
- Attendance records with present, absent, late, and excused statuses.
- Assessments and marks, with term and academic-year tracking.
- Class report sheets with subject averages and automatic class ranking. Use **Imprimer / PDF** and choose **Save as PDF** in the browser print dialog.
- Fee receipts and payment tracking.
- Dining menu plans and student welfare notes with follow-up dates and guardian-contact tracking.
- School-scoped records and role checks on the server.

## Requirements

- PHP 8.3 or newer and Composer.
- Node.js 22 or newer and npm.
- SQLite for local use, or a supported MySQL/MariaDB database for deployment.

## Local setup

```sh
composer install
cp .env.example .env
php artisan key:generate
```

Set `DB_CONNECTION=sqlite` in `.env`, then create `database/database.sqlite` (on Windows, create an empty file with that name). Run:

```sh
php artisan migrate
npm install
npm run build
php artisan serve
```

Open `http://127.0.0.1:8000`. The first registration creates the school and the director account. Later staff accounts are provisioned by the director. Use a unique password of at least 12 characters. For production, configure HTTPS, backups, mail delivery, a strong `APP_KEY`, and a supported production database before onboarding real student data.

## Roles

| Role | Main access |
| --- | --- |
| Director principal | School setup, staff, classes, courses, all school modules |
| Économe | Learner lookup and payment records |
| Direction internat | Learner lookup, attendance, meal plans, welfare follow-up |
| Encadreur | Learner lookup, attendance, welfare follow-up |
| Enseignant | Learner lookup, assigned courses, attendance, marks, report sheets |

Every API operation checks the signed-in user's school and role on the server. The web interface is not a substitute for deployment security: configure HTTPS and backups, protect access to the host, and define local privacy and retention procedures before using real records.

## Project structure

- `app/Http/Controllers` — authentication and school operations.
- `app/Models` — school, class, course, and student models.
- `database/migrations` — the school management schema.
- `resources/js` — React user interface.
- `resources/css` — responsive interface styles.

## License and attribution

MIT License. See [LICENSE](LICENSE). The source and releases are published at [github.com/kevinhakizimana/openedumanager](https://github.com/kevinhakizimana/openedumanager). Please preserve the attribution to **Kevin Hakizimana** in forks and derivative project descriptions.
