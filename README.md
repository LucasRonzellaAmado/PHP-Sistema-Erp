# NexusFlow ERP

NexusFlow is a web-based ERP for small and medium-sized retail businesses, written in plain PHP with a MySQL/MariaDB database. It covers point of sale, inventory, quotes, cash register control, accounts payable and receivable, purchasing, deliveries, management reports and role-based access control, with data isolation between companies (multi-tenant).

It is a personal project and also the subject of the author's undergraduate thesis in Computer Science.

> The user interface is in Brazilian Portuguese. Source code, comments and logs are in English.

---

## Table of Contents

- [Features](#features)
- [Tech Stack](#tech-stack)
- [Project Structure](#project-structure)
- [Security](#security)
- [Getting Started](#getting-started)
- [Production Deployment](#production-deployment)
- [Known Limitations](#known-limitations)
- [Changelog](#changelog)
- [Author](#author)

---

## Features

### Sales
- **Point of Sale (PDV):** product search or barcode scanner input, discounts, delivery with shipping fee, and payment by cash, Pix, debit/credit card or **store credit** ("fiado"), with customer credit limit checks.
- **Quotes:** create, approve and cancel quotes, print them as PDF, and open any pending quote in the POS with customer and items preloaded. The quote is approved in the same transaction that records the sale.
- **Deliveries:** dispatch board (assign a courier) and delivery completion.
- **Sales and quote history:** filters by period and status, receipt reprint.

### Cash Register
- Shift opening and closing, comparing the physically counted amounts (cash, card, Pix) with the amount expected by the system.
- Manual cash withdrawals and deposits.

### Master Data
- **Customers:** individuals and companies, address, credit limit, purchase history and outstanding balance.
- **Suppliers:** tax data, address, contacts and bank/Pix details.
- **Products:** prices, tax fields, supplier, category, brand, batch and expiry date. Products are deactivated instead of deleted, so sales history is preserved.
- **Categories, brands and payment methods:** managed lists instead of free text.

### Purchasing and Finance
- **Purchase orders:** built from a supplier's product list; an account payable is created automatically.
- **Accounts payable and receivable:** manual entries, status filters (pending, overdue, paid) and one-click settlement.

### Invoices (internal control)
- Invoice status management, cancellation with reason and batch XML export. **The system does not issue electronic invoices with the Brazilian tax authority (SEFAZ)**; that requires a digital certificate and an accredited provider and is out of scope.

### Reports
- ABC product curve, sales commissions (configurable rate), stock valuation, customer ranking and a simplified income statement.

### Administration
- **Users and roles:** six roles (`admin`, `gerente`, `vendedor`, `caixa`, `estoque`, `entregador`); each role only sees the screens it needs. Couriers (`entregador`) only see the delivery board: they take pending orders under their own name and complete their own deliveries. A `super_admin` role manages companies.
- **Profile:** password change.
- **Audit log:** sensitive actions (logins, failed logins, sales, quotes, cash register, finance, invoices and master data changes) with user, IP, timestamp and details. Available to `admin` and `gerente`.

---

## Tech Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.0+ with `mysqli` (prepared statements) |
| Database | MySQL / MariaDB |
| Frontend | HTML5, CSS3, vanilla JavaScript |
| Libraries (CDN) | SweetAlert2 11, Select2 4.1.0-rc.0, Chart.js, jQuery 3.6 |
| Web server | Nginx (reverse proxy + PHP-FPM), Apache or IIS |

No framework and no dependency manager are used. Each page is a self-contained PHP file, which keeps the project small and easy to follow.

---

## Project Structure

```
.
├── action/          # Form/action endpoints (logout, sale processing, delivery status)
├── api/             # JSON endpoints consumed by the front-end via fetch()
├── include/         # Shared core: database, session, auth guard, CSRF, audit log, sidebar
├── assents/         # CSS, JavaScript and images
├── migrations/      # SQL migrations (idempotent)
├── deploy/          # Sample web server configuration
├── *.php            # Application pages, one per feature
└── .env.example     # Environment template

../.env              # Database credentials, stored OUTSIDE the web root
```

Database tables, columns and file names are in Portuguese for backward compatibility with existing installations.

Every protected page checks the user's role on the server (`$_SESSION['nivel']`); hiding a menu entry is never the only access control.

---

## Security

- Passwords hashed with `password_hash` / `password_verify` (bcrypt), minimum length of 8 characters. Legacy plain-text passwords are upgraded on the next successful login; a stored hash can never be used as a password.
- Prepared statements for all queries that receive user input. The remaining direct queries only interpolate integer-cast values or constants.
- CSRF protection (synchronizer token) on every form and on every `fetch()` call that changes data.
- Login throttling stored server-side: 5 failed attempts from the same IP or for the same login within 15 minutes block new attempts. Unknown logins take the same time to reject as wrong passwords.
- Session cookies with `HttpOnly`, `SameSite=Lax` and `Secure` when served over HTTPS; strict session mode, session id and CSRF token regenerated on login, 2-hour idle timeout.
- Security headers on every response: `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy` and a restrictive `Content-Security-Policy` (frame-ancestors, base-uri, form-action, object-src). `X-Powered-By` is removed and `display_errors` is forced off.
- User role and account/company status are re-validated against the database on every request, so deactivated accounts lose access immediately.
- Sale and purchase prices and stock levels are always recalculated on the server.
- Multi-tenant isolation: every business table has an `empresa_id` column and queries filter by the logged-in user's company.
- `.env` lives outside the web root. `.htaccess` (Apache), `web.config` (IIS) and `deploy/nginx-nexusflow.conf` (Nginx) deny access to hidden files, `include/`, `migrations/`, `deploy/` and internal file types.
- Audit log of sensitive actions.

Open items: systematic XSS review of every output, server-side validation of every form field, automated database backups and HTTPS in production.

---

## Getting Started

### Requirements
- PHP 8.0 or newer with the `mysqli` extension
- MySQL or MariaDB
- A web server (Nginx + PHP-FPM, Apache/XAMPP/WAMP) or PHP's built-in server for local testing

### Installation

1. Clone the repository:
   ```bash
   git clone https://github.com/LucasRonzellaAmado/Erp_System.git
   ```

2. Copy `.env.example` to `.env`, fill in your database credentials and place the file **one level above** the project directory, so it is never served by the web server:
   ```ini
   DB_HOST=localhost
   DB_USER=db_user
   DB_PASS=db_password
   DB_NAME=erp
   DB_PORT=3306
   ```
   Example: project in `/var/www/erp/`, `.env` in `/var/www/.env`.

3. Run the migrations, in order, on top of the base schema (`usuarios`, `clientes`, `estoque`, `vendas`, ...). In DBeaver use **Execute SQL Script** (Alt+X):
   ```
   migrations/000_RODAR_TUDO.sql            # 001-005: master data, finance, audit log, purchase orders
   migrations/006_indices_performance.sql   # indexes
   migrations/007_multi_tenant.sql          # companies table and empresa_id on every business table
   migrations/008_fechamento_caixa_auditoria.sql  # cash register closing columns, audit log safeguards
   migrations/009_courier_role.sql          # 'entregador' role
   ```
   All migrations are idempotent and can be re-run safely.

4. Start the application:
   - **Local:** run `php -S localhost:8000` in the project root and open `http://localhost:8000/login.php`.
   - **Apache/WAMP/XAMPP:** copy the project into the server directory and open `/login.php`.

### Multi-tenancy

Migration 007 promotes the user with id 1 to `super_admin`. That user only sees the **Empresas** screen, where each new company is created together with its first `admin` user. Default payment methods and a walk-in customer ("Consumidor Final") are created automatically. Logins (`usuarios.usuario`) are unique across all companies.

---

## Production Deployment

1. Deploy **only the project files** (no `.git`, `*.sql` or backups) as the web root.
2. Place `.env` one level above the web root. Never keep a copy inside it.
3. Run the migrations listed above.
4. **Nginx:** Nginx ignores `.htaccess`. Add the rules from `deploy/nginx-nexusflow.conf` to your `server { }` block, then:
   ```bash
   sudo nginx -t && sudo systemctl reload nginx
   curl -I http://YOUR_SERVER/.env   # must return 403 or 404
   ```
   If a `.env` was ever reachable from the browser, delete the copy inside the web root and rotate the database password.
5. Replace every test password before going live.
6. In `php.ini`, set `display_errors = Off` and `log_errors = On`. Application errors are written to the PHP error log with a component prefix such as `[sale]`, `[cash-register]`, `[company]` or `[audit]`.
7. Serve the application over HTTPS; the session cookie then carries the `Secure` flag automatically.
8. Keep PHP on a supported, fully patched release and run it through PHP-FPM. Never expose `php-cgi` directly, especially on Windows (CVE-2024-4577 allowed remote code execution through PHP-CGI argument injection).

---

## Known Limitations

NexusFlow is not a replacement for a full fiscal/accounting ERP. Out of scope:
- Electronic invoice issuance (NF-e / NFC-e) with SEFAZ
- Payroll and HR
- Statutory accounting (fiscal books, SPED)
- Multiple branches sharing the same inventory

The system has not yet been validated in production by a real retail business.

---

## Changelog

**Bug fixes**
- Cash register closing returned HTTP 500 (missing columns) and stored the counted amount multiplied by 100.
- Company creation could hang; the walk-in customer insert referenced a non-existent column. Database errors are now reported to the user and logged.
- "Generate sale" from a quote now opens the POS with the quote preloaded instead of converting it silently.
- Audit log: available to managers, missing actions added, insert failures logged instead of silently ignored.
- Nginx configuration to block `/.env`, `/.git` and internal directories.

**Security hardening**
- Fixed SQL injection in `fiscal.php`, `historico-orcamento.php` and `caixa.php`.
- Migrated plain-text passwords to bcrypt with transparent upgrade on login.
- Server-side revalidation of prices and stock on every sale.
- Role checks added to pages that previously only checked authentication.
- Fixed stored XSS in about 15 places.
- Removed debug scripts that modified data without authentication.
- CSRF tokens, login throttling and hardened session cookies.

**Previously broken features**
- Saving quotes and purchase orders, cancelling invoices and deleting products had no backend endpoint.
- Customer registration inserted into a non-existent column.
- Purchase order tables did not exist in the database.
- Editing a product silently cleared about 20 fields.
- Newly created suppliers never appeared in purchase orders.

**New modules**
- Users and roles, accounts payable/receivable (integrated with POS credit sales), master data, management reports, audit log and multi-tenancy.

---

## Author

**Lucas Ronzella Amado** — Computer Science undergraduate, FAM – Faculdade de Americana.
