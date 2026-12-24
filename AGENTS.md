# Project rules (KSS-SMS)

KSS-SMS is a school management system for one school: Laravel 13, MySQL 8.4, Windows with Laragon.

1. Inspect the existing code and database before changing anything.
2. Never run migrate:fresh, migrate:reset, db:wipe or anything that deletes data on the development database (kss_sms). Tests use kss_sms_test only.
3. Never edit migrations that are already applied or committed. Add new migrations instead.
4. Do not install, update or remove packages without the owner's approval. Do not install Laravel Boost.
5. There are exactly seven roles. No Accountant role and no fees or finance module.
6. Enforce authorization on the server (gates and policies), not only in views.
7. Keep integer primary keys. Synced tables also have a uuid and row_version, so change them through model updates, not bulk query updates.
8. Store dates in Gregorian form. Screens show Ethiopian dates too (the @dual tag).
9. Write important actions to the audit log. Never log passwords or activation codes.
10. Never commit .env or secrets. Run php artisan test before committing and keep commits focused.