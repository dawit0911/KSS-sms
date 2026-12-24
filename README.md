# KSS-SMS

KSS-SMS is a school management system for one school, built with Laravel 13 and MySQL. Current delivery surface is the web application; a Telegram bot and Mini App and a Windows Electron app with offline sync are planned.

There are exactly seven roles: Super Admin, School Admin, Registrar, Academic Head, Teacher, Parent and Student. There is no Accountant role and no fees or finance module.

## Technology

- PHP ^8.3 and Laravel ^13.17
- MySQL 8.4 (local development with Laragon on Windows)
- Blade views with simple inline styles
- PHPUnit tests on a separate database named kss_sms_test

## Done and verified (tests and browser)

- Login by username, activation codes, account management, role assignment, password change
- Permissions from config/permissions.php, audit log, Ethiopian calendar dates beside normal dates
- Academic years and two semesters, classes, sections, subjects, subjects per class per year
- Teachers, their login accounts, teaching assignments and homeroom teachers

## In progress and planned

1. Students, enrollments and student accounts
2. Parents and guardians, verified links, Telegram linking
3. Excel import of about 1,100 students, with bulk account slips
4. Attendance with correction history
5. Examinations, marks, grading, report cards
6. Announcements and notifications
7. Telegram bot and Mini App
8. Electron desktop app with offline synchronization

## Local setup (Windows and Laragon)

~~~
cd C:\laragon\www\KSS-sms
composer install
copy .env.example .env
php artisan key:generate
~~~

In .env set DB_CONNECTION=mysql and your local database name and credentials, then create the empty databases kss_sms and kss_sms_test.

~~~
php artisan migrate
php artisan db:seed
php artisan kss:create-super-admin
php artisan serve
~~~

db:seed creates roles and permissions only. It never creates users or passwords.

## Tests

~~~
php artisan test
~~~

Tests run only against a database whose name ends in _test and refuse to run otherwise. Start MySQL first.

## Rules for contributors and AI assistants

See AGENTS.md.