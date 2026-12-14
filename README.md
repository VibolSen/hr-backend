# HRM System — Backend API (`hr-backend`)

REST API backend for the **Bilingual (English / Khmer) Human Resource Management System (HRM System)**, built with **Laravel 13**, **Sanctum**, **MySQL**, and **MinIO S3-compatible storage**.

> **Companion Frontend Repository:** [VibolSen/hr-frontend](https://github.com/VibolSen/hr-frontend)

---

## Core Capabilities

- **Auth, Profile CRUD & Security:** Laravel Sanctum Bearer tokens, TOTP MFA with recovery codes, Enterprise SSO providers, password change, active session revocation, MinIO profile avatar upload/delete, emergency contacts CRUD, and rate-limited auth endpoints.
- **Granular RBAC & Audit Logs:** Role/permission matrix (`super_admin`, `hr_admin`, `manager`, `employee`) enforced via `permission:*` middleware, ownership/IDOR scoping, and immutable audit logging.
- **Organization & Core HR:** Reporting Org Chart, Departments, Teams, Locations, Cost Centers, Employee Directory, Employment History, Custom Fields, MinIO Employee Documents, and Bulk CSV Import/Export.
- **Leave, Attendance & Lifecycle:** Leave policies, accrual engine, team calendar conflict detection, web clock-in/out with Haversine geo-fencing, shifts, overtime, timesheets, onboarding checklists, offboarding & auto-deactivation (`hrm:offboarding-deactivate`).
- **Documents, Payroll & Talent:** MinIO document repository with versioning & e-signatures, Manager Self-Service (MSS), Gross-to-Net Payroll (Cambodia tax/NSSF), benefits, expenses, Recruitment/ATS + public `/api/v1/careers`, Performance (OKRs, 360 reviews, 9-Box, PIPs, succession), Learning & Development, and Anonymous Engagement Surveys.
- **Compliance, AI & MCP:** GDPR/Cambodia GDT & NSSF reminders, multi-level workflows, in-app notifications, HR analytics & custom reports, bilingual EN/KM AI Assistant, Google Workspace / M365 / Accounting GL connectors, Webhooks, MCP Server (`/api/v1/mcp/tools`, `/api/v1/mcp/call`), and automated MinIO backups (`hrm:db-backup`).
- **Bilingual (`en` / `km`):** Automatic locale resolution via `SetLocale` middleware (`Accept-Language` header → user DB locale → fallback) with localized responses in `lang/en/messages.php` and `lang/km/messages.php`.

---

## Tech Stack

- **Framework:** Laravel 13.17 (PHP 8.4+ / 8.6)
- **Authentication:** Laravel Sanctum v4.5 + TOTP MFA
- **Database:** MySQL 8+ / 9+ (`hrm_system`, 20 migrations)
- **Object Storage:** MinIO S3-compatible storage (`hrm-storage` bucket)

---

## Quick Start

### 1. Configure Environment

Copy `.env.example` to `.env` and configure MySQL and MinIO:

```env
APP_NAME="HRM System"
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=hrm_system
DB_USERNAME=root
DB_PASSWORD=your_password

FILESYSTEM_DISK=minio
MINIO_ACCESS_KEY_ID=hrm_admin
MINIO_SECRET_ACCESS_KEY=hrm_minio_password
MINIO_DEFAULT_REGION=us-east-1
MINIO_BUCKET=hrm-storage
MINIO_ENDPOINT=http://127.0.0.1:9010
MINIO_USE_PATH_STYLE_ENDPOINT=true
```

### 2. Install, Migrate & Seed

```bash
composer install
php artisan key:generate
php artisan migrate --seed
```

### 3. Run the API Server

```bash
php artisan serve --host=127.0.0.1 --port=8000
```

Verify health (checks both MySQL and MinIO):

```bash
curl http://127.0.0.1:8000/api/health
```

---

## Seeded Demo Accounts

All demo accounts use password **`password123`**:

| Role | Email | Default Locale |
|---|---|---|
| Super Admin | `admin@hrm.local` | `en` |
| HR Admin | `hr@hrm.local` | `km` |
| Manager | `manager@hrm.local` | `en` |
| Employee | `employee@hrm.local` | `km` |

---

## Useful Commands

```bash
# Run full PHPUnit test suite (19 tests, 178 assertions)
php artisan test

# Verify production config/route/view caching
php artisan optimize && php artisan optimize:clear

# Run automated offboarding deactivation
php artisan hrm:offboarding-deactivate

# Run automated MinIO database backup
php artisan hrm:db-backup
```

---

## Related Repository

- **Frontend Web App (Next.js 16):** [https://github.com/VibolSen/hr-frontend](https://github.com/VibolSen/hr-frontend)
