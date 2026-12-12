﻿# SmartCRM

A multi-tenant Customer Relationship Management (CRM) application built to help organizations manage their customers, sales activities, teams, and daily workflows from a centralized workspace.

## Overview

SmartCRM is a web-based CRM application built with Laravel, React, and Inertia.js. It uses an organization-based workspace structure to keep business data separated between organizations.

The project focuses on practical CRM workflows, workspace management, and a clean, responsive interface.

## Features

- **Authentication** — User registration, login, password reset, and account access.
- **Organization Management** — Organization-based workspaces and active workspace switching.
- **Team Management** — Organization memberships, invitations, and team-related workflows.
- **Lead Management** — Manage and track potential customers.
- **Contact Management** — Maintain customer contact information and company associations.
- **Company Management** — Organize business and company records.
- **Deal Management** — Sales pipeline and deal workflow interface.
- **Tasks and Activities** — Organize follow-ups and business activities.
- **Calendar** — View scheduled work and activities.
- **Dashboard** — Workspace overview and business activity information.
- **Search and Notifications** — Access relevant workspace information.
- **FAQ Chatbot** — Built-in rule-based help chatbot without external AI APIs.
- **Roles and Permissions Foundation** — Platform and organization-level authorization foundations.

> Note: Features and permission workflows are under active development. Not every advanced CRM or RBAC capability should be considered production-ready.

## Technology Stack

### Backend
- PHP 8.2+
- Laravel 12
- MySQL 8+

### Frontend
- React 19
- Inertia.js
- Bootstrap 5
- Vite 7
- JavaScript

### Development Tools
- Composer
- Node.js and npm
- Git
- PHPUnit

## Requirements

Install the following before setting up the project:

- PHP 8.2 or later
- Composer
- Node.js and npm
- MySQL 8 or later
- Git

For Windows development, XAMPP can be used for the PHP environment. A separate MySQL installation can also be configured if required.

## Installation

### 1. Clone the repository

```bash
git clone https://github.com/kmramar/SmartCRM.git
cd SmartCRM
```

### 2. Install PHP dependencies

```bash
composer install
```

### 3. Install frontend dependencies

```bash
npm install
```

### 4. Configure environment

Copy the example environment file:

**Windows PowerShell:**
```powershell
Copy-Item .env.example .env
```

**Linux/macOS:**
```bash
cp .env.example .env
```

Generate the application key:

```bash
php artisan key:generate
```

### 5. Configure the database

Create a MySQL database for the application.

Update the database settings in `.env` according to your local MySQL configuration:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=smartcrm
DB_USERNAME=root
DB_PASSWORD=
```

Change the port, username, and password according to your environment.

### 6. Run database migrations

```bash
php artisan migrate
```

### 7. Build frontend assets

For development:

```bash
npm run dev
```

For a production asset build:

```bash
npm run build
```

### 8. Start the Laravel development server

```bash
php artisan serve
```

Open the local URL displayed by Laravel in your browser.

## Testing

Run the Laravel test suite:

```bash
php artisan test
```

Run the frontend production build:

```bash
npm run build
```

The PHPUnit configuration may need to be adjusted for your local test database before running the tests.

## Platform Super Admin

Platform Super Admin access is managed through a dedicated Artisan command. The target user must already exist.

Grant access:

```bash
php artisan platform:grant-super-admin user@example.com
```

Revoke access:

```bash
php artisan platform:grant-super-admin user@example.com --revoke
```

These operations are recorded in the platform audit log.

Replace the example email with the email address of the intended existing user.

## Security Notes

- Never commit your `.env` file or real application credentials.
- Keep database passwords and API credentials private.
- Use a separate database for automated testing.
- Configure secure environment settings before any production deployment.
- Review permissions and access controls before deploying the application.

## Project Status

SmartCRM is an actively developed project. Features, workflows, and authorization capabilities may evolve as development continues.

## Author

**Amar Kumar**

GitHub: [@kmramar](https://github.com/kmramar)

---

Built with Laravel, React, and Inertia.js.
