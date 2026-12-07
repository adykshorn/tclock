# ICHS Timecard

Small PHP/MySQL timecard app for `timecard.ichs-int.org`.

## Default access

- URL: `http://timecard.ichs-int.org/`
- Seed admin email: `admin@ichs-int.org`
- Seed admin password: `ChangeMe!2026`

## Stack

- PHP 8.3
- MySQL 8
- Bootstrap 5 + Tom Select via CDN

## Database

- Database: `timecard_app`
- App DB user: `timecard_user`
- Schema: [`database/schema.sql`](/var/www/html/database/schema.sql)
- Seed data: [`database/seed.sql`](/var/www/html/database/seed.sql)

## Mail behavior

- The app attempts to send mail with PHP `mail()`.
- If the server does not have a mail transport configured, messages are written to [`storage/mail`](/var/www/html/storage/mail).

## Current feature set

- Searchable employee picker sign-in
- Role-based dashboards for admins, managers, and standard users
- Pay period settings with weekly, biweekly, and monthly cadence
- Punch in/out with duplicate-state override option
- Missed punch requests with manager review flow
- Admin/manager punch editing, deletion, and manual additions with audit notes
- Teams, managers, users, reports, and password resets

## Server notes

- Apache `ServerName` is set to `timecard.ichs-int.org`
- System time is synchronized with NTP
