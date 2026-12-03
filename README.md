# The Online ID Generator System (Render + Aiven Cloud MySQL)

A PHP 8.2 & MySQLi web application for designing ID card templates, generating printable/downloadable ID cards (`html2canvas` + PHP GD), and managing system settings and users — upgraded for **PHP 8.2**, **Render Docker deployment**, and **Aiven Cloud MySQL (SSL)**.

---

## Live Application & Endpoints

- **Live App URL:** `https://the-online-id-generator-system.onrender.com/`
- **Admin Login Page:** `https://the-online-id-generator-system.onrender.com/admin/login.php`
- **1-Click DB Setup & Importer:** `https://the-online-id-generator-system.onrender.com/db_setup.php`
- **Database Health Check (JSON):** `https://the-online-id-generator-system.onrender.com/db_setup.php?health=1`

### Default Admin Credentials
- **Username:** `admin`
- **Password:** `admin123`

> **Security Tip:** Change the default admin password immediately after first login via **My Account** (`admin/index.php?page=user`).

---

## Aiven Cloud MySQL Environment Variables

Configure the following environment variables in your **Render Web Service -> Environment** (or via `render.yaml` Blueprint):

| Variable | Example / Default | Description |
|---|---|---|
| `DB_SERVER` | `mysql-xxxx.aivencloud.com` | Aiven MySQL service host |
| `DB_PORT` | `26284` | Aiven custom 5-digit MySQL port |
| `DB_USERNAME` | `avnadmin` | Aiven MySQL username |
| `DB_PASSWORD` | `your-aiven-password` | Aiven MySQL password |
| `DB_NAME` | `defaultdb` | Target database name on Aiven |
| `DB_SSL` | `true` | Enables `mysqli_init()` + `MYSQLI_CLIENT_SSL` |
| `BASE_URL` | `https://your-app.onrender.com/` | Optional explicit base URL (auto-detected if omitted) |

---

## Deployment Guide (Render + Aiven)

1. **Create Aiven MySQL Service:**
   - Sign in to Aiven Console and create a **MySQL 8** service.
   - Copy the **Host**, **Port**, **User** (`avnadmin`), **Password**, and **Database** (`defaultdb`).
2. **Deploy on Render (Docker / Blueprint):**
   - Connect GitHub repo `https://github.com/abadhbiharisd-98/The-Online-ID-Generator-System` to Render.
   - Render detects `render.yaml` & `Dockerfile` (`php:8.2-apache` with `mysqli`, `pdo_mysql`, `gd`, `zip`, `rewrite`, `headers`).
   - Add the Aiven MySQL environment variables listed above.
3. **1-Click Import Database Schema:**
   - Open `https://<your-render-app>.onrender.com/db_setup.php` in your browser.
   - Verify **Connection Status: Connected** and **SSL Encryption: Encrypted**.
   - Click **1-Click Import SQL Dump** to import `id_generator/database/id_generator_db.sql`.
   - Click **Go to Admin Login** and sign in with `admin` / `admin123`.

---

## Project Modifications Summary

- **Backups:** All modified original files are preserved alongside `.original` backups.
- **PHP 8.2 & Aiven SSL:** Updated `initialize.php`, `config.php`, `classes/DBConnection.php`, `classes/SystemSettings.php`, `classes/Login.php`, `classes/Master.php`, `classes/Users.php`, and admin views with constructor property initialization, `mysqli_init()` + `MYSQLI_CLIENT_SSL`, custom port support, and `mysqli_result` null-checks.
- **Render Reverse Proxy Fixes:** Added `Dockerfile`, `start.sh` (dynamic `$PORT`, `UseCanonicalName Off`, `UseCanonicalPhysicalPort Off`, `AllowOverride All`), `render.yaml`, direct file routing (`admin/login.php`, `admin/index.php`), and port-stripping `.htaccess` rules.
- **1-Click Importer:** Added `id_generator/db_setup.php` with Aiven `sql_require_primary_key` compatibility and `/db_setup.php?health=1` JSON health endpoint.
