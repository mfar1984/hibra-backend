# hibra-backend

The HibraOS portal (portal.hibra.org) and, later, the firewall API
(api.hibra.org). Laravel 13, PHP 8.3 or newer, MySQL.

Built so far: the admin's System pages.

- **Sign-in**: e-mail and password, then a six-digit code from an
  authenticator app. Every admin account must set one up at first sign-in.
  Wrong passwords are held back per address and e-mail.
- **General**: site, company, branding and sign-in security (session length,
  attempts, admin only from given addresses).
- **Integration**: SMTP e-mail with a test button, Cloudflare token, API keys
  (shown once, stored as a hash).
- **Account Management**: Administrator, Staff, Partner and Customer tabs.
- **Roles Management**: roles across, areas down, View/Create/Edit/Delete.
- **Logging**: Audit Log and Security Log, filters, CSV export. Lines cannot
  be changed or deleted.

Also in the admin, each a list with search, filters, add and edit:

- **Firewalls**: all firewalls, activations (licence keys and history),
  trials (extend or end; the network is never cut off), public names sent to
  Cloudflare on the admin's press.
- **Customers**: organisations and their contacts.
- **Partners**: partners, applications (approve makes a partner), marketing
  kit files (private, downloaded through the admin).
- **Releases**: ISO files with SHA-256, and downloads.
- **Threat Map**: data shared by firewalls whose owners turned sharing on,
  and those sources.
- **Content**: security advisories and release notes.

Customers register themselves, with no approval: at `/register` in the portal, or
from a firewall (`POST /api/v1/register`, then `/register/confirm`). A code sent by
e-mail proves the address, so a mail server must be set under System > Integration.
A registered key starts with no licence; a bought one is added to it. System >
General > Portal closes registration.

The admin is not at `/admin`: it sits on the path set by `ADMIN_PATH`. The
root of the portal answers 404 until the partner and customer areas exist.

## Run on this PC

```
composer install
cp .env.example .env        # set DB_* and ADMIN_PATH
php artisan key:generate
php artisan migrate
php artisan hibra:admin you@example.com --name="Your Name"
php artisan serve --port=8001
```

`php artisan test` runs the tests (SQLite in memory).

## cPanel

1. MySQL Databases: make a database and a user, give the user all privileges.
2. Domains: add `portal.hibra.org` with document root
   `/home/<account>/hibra-backend/public`.
3. Terminal:

```
cd ~ && git clone https://github.com/mfar1984/hibra-backend.git
cd hibra-backend
composer install --no-dev --optimize-autoloader
cp .env.example .env && nano .env   # APP_ENV=production, APP_DEBUG=false,
                                    # APP_URL=https://portal.hibra.org, DB_*, ADMIN_PATH
php artisan key:generate
php artisan migrate --force
php artisan hibra:admin you@example.com --name="Your Name"
php artisan optimize
```

After each update: `git pull && php artisan migrate --force && php artisan optimize`.
