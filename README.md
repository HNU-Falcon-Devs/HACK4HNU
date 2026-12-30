<div align="center">

  <img src="hnu-logo.png" alt="Holy Name University Logo" width="120" />

  # HNU CTF PLATFORM
  ### College of Engineering and Computer Studies CTF Platform
  **Holy Name University**<br>
  **Powered by Falcon Devs**

  <!-- Badges -->
  <p align="center">
    <img src="https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP" />
    <img src="https://img.shields.io/badge/React-18.x-61DAFB?style=for-the-badge&logo=react&logoColor=black" alt="React" />
    <img src="https://img.shields.io/badge/Vite-6.x-646CFF?style=for-the-badge&logo=vite&logoColor=white" alt="Vite" />
    <img src="https://img.shields.io/badge/TailwindCSS-3.x-38B2AC?style=for-the-badge&logo=tailwind-css&logoColor=white" alt="Tailwind" />
    <img src="https://img.shields.io/badge/MySQL-8-4479A1?style=for-the-badge&logo=mysql&logoColor=white" alt="MySQL" />
    <img src="https://img.shields.io/badge/OS-Windows_CMD-0078D6?style=for-the-badge&logo=windows&logoColor=white" alt="Windows" />
  </p>

  <p align="center">
    <a href="#key-features">Features</a> •
    <a href="#project-directory-structure">Project Structure</a> •
    <a href="#system-prerequisites">Prerequisites</a> •
    <a href="#installation--setup-guide">Installation</a> •
    <a href="#running-the-platform-windows-cmd">Execution Guide</a> •
    <a href="#troubleshooting">Troubleshooting</a>
  </p>
</div>

---

## Table of Contents

- [Platform Overview](#platform-overview)
- [Key Features](#key-features)
- [Technology Stack](#technology-stack)
- [Project Directory Structure](#project-directory-structure)
- [System Prerequisites](#system-prerequisites)
- [Installation & Setup Guide](#installation--setup-guide)
- [Running the Platform (Windows CMD)](#running-the-platform-windows-cmd)
- [User Roles & Permissions](#user-roles--permissions)
- [Troubleshooting](#troubleshooting)
- [Contributors](#contributors)
- [Developers](#developers)

---

## Platform Overview

The **HNU CTF Platform** is a self-hosted web application for cybersecurity competitions, workshops, and classroom events at **Holy Name University**. A Windows host runs the React interface, PHP API, and MySQL database. Teams connect through a browser on the same local network.

```text
                    +----------------------------------------+
                    |      HOST PC (Administrator / Server)  |
                    |  - PHP API Backend (:8000)             |
                    |  - MySQL Database (3307       )        |
                    |  - Vite development UI    (:5173)      |
                    +-------------------┬--------------------+
                                        | (Local Wi-Fi / LAN)
           +----------------------------+----------------------------+
           |                                                         |
           v                                                         v
+-----------------------+                                 +-----------------------+
| Participant Team 1    |                                 | Participant Team 2    |
| http://<HOST_IP>:5173 |                                 | http://<HOST_IP>:5173 |
+-----------------------+                                 +-----------------------+
```

---

## Key Features

### For Participants

- View personal progress, team scores, and contribution charts.
- Follow the synchronized competition clock and read announcements and rules.

### For Administrators & SOC Operators

- Manage accounts, team rosters, event announcements, and the competition clock.
- Review individual and team rankings and preview the participant interface in read-only mode.
- Monitor activity, investigate incidents, and manage account suspensions and IP restrictions.

---

## Technology Stack

| Layer | Languages and tools |
| --- | --- |
| UI | HTML, CSS, JavaScript (JSX), React 18, Tailwind CSS, Lucide React, Recharts |
| Build | Node.js, npm, Vite, PostCSS, Autoprefixer |
| Backend | PHP, PDO MySQL, JSON over HTTP |
| Database | MySQL 8, SQL, `utf8mb4` |
| Windows helpers | Batch (.bat), VBScript (.vbs) |

---

## Project Directory Structure

~~~text
HACK4HNU/
|-- database_schema.sql      Empty MySQL tables for a new installation
|-- scripts/setup-database.php  Local app account and password migration
|-- scripts/create-admin.php First administrator setup (CLI only)
|-- backend/
|   |-- api/             PHP endpoints for the web interface
|   |-- config/          MySQL connection settings
|   |-- includes/        Shared application logic
|   `-- middleware/      Session and permission checks
|-- frontend/
|   |-- src/
|   |   |-- components/  Reusable interface elements
|   |   |-- pages/       Participant and administrator views
|   |   `-- services/    API client
|   |-- public/          Static files
|   |-- dist/            Compiled interface
|   |-- package.json     Dependencies and npm scripts
|   `-- vite.config.js   Development server and API proxy
|-- index.php            Web entry point
`-- router.php           PHP development router
~~~

---

## System Prerequisites

Ensure the following tools are installed on the **Host Windows PC**:

| Requirement | Recommended Version | Download Link |
| :--- | :--- | :--- |
| **Windows OS** | Windows 10 / 11 (64-bit) | Included with PC |
| **Laragon** | PHP 8.3 with PDO MySQL and MySQL 8 | [Laragon](https://laragon.org/) |
| **XAMPP** (alternative) | PHP with PDO MySQL and a compatible database | [Apache Friends](https://www.apachefriends.org/) |
| **Git** | Git for Windows | [Git](https://git-scm.com/) |
| **Node.js** | Node.js 22 with npm | [Node.js](https://nodejs.org/) |
| **Web browser** | Chrome, Edge, Firefox, or Brave | Installed locally |


---

## Installation & Setup Guide

### Step 1. Clone the repository

Use Git, Node.js 22 with npm, and Laragon with PHP 8.3 and MySQL 8. Open Laragon Terminal and clone the project.

```powershell
git clone https://github.com/HNU-Falcon-Devs/HACK4HNU.git
cd HACK4HNU
```

### Step 2. Configure MySQL

Start MySQL in Laragon and connect through HeidiSQL at `127.0.0.1:3307`. Use the same Windows profile for setup and for running PHP.

**Upgrading an existing installation?** Stop the web app and make a private backup first. Skip the import and first-admin creation.

- If you have no private database configuration yet, run **Configure the application account** below once. It removes the legacy plaintext password column and keeps existing login hashes.
- If you already have a private configuration, keep it. In HeidiSQL, select `hnu_ctf` as a database administrator and run `SHOW COLUMNS FROM users LIKE 'assigned_secret';`. **Only if it returns no rows**, run the following migration. Then continue with step 4.

```sql
ALTER TABLE users
  MODIFY password_hash VARCHAR(255) NULL,
  ADD assigned_secret BLOB NULL;
```

For a fresh installation, open a HeidiSQL query tab and run the following statement. If the database already exists, stop and check which installation it belongs to.

```sql
CREATE DATABASE hnu_ctf CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Refresh the database list and select `hnu_ctf`. Use **File → Load SQL file** to open [database_schema.sql](database_schema.sql) from the repository root. Run the entire file with **F9**. Run `SHOW TABLES;` to confirm that all 14 tables exist. The schema contains no accounts, passwords, event content, or submissions. Keep database exports and local credentials out of Git.

#### Configure the application account

From the repository root, use a MySQL administrator with permission to create users and grant database access. Replace `root` and `3307` as needed. For a password-protected MySQL administrator, run this in PowerShell. The prompt hides your password and keeps it out of command history.

```powershell
$credential = Get-Credential -UserName root -Message "Local MySQL administrator"
$credential.GetNetworkCredential().Password | php scripts/setup-database.php $credential.UserName 3307 --password-stdin
Remove-Variable credential
```

If your local Laragon administrator has no password, run `php scripts/setup-database.php root 3307` instead. The administrator is only used during setup. The application uses a separate, randomly generated MySQL account limited to reading and writing data in `hnu_ctf`.

The script writes private settings to `%USERPROFILE%\.hack4hnu\database.json` on Windows and refuses to overwrite an existing file. Keep it outside the project and out of Git. For another installation, set `HNU_CONFIG_FILE` to a different absolute private path in both the setup and server terminals.

After upgrading, change passwords that were previously stored in plaintext or reused from older releases. Existing Git history still contains retired demo credentials. Never reuse them.

### Step 3. Create the first administrator

From the repository root in Laragon Terminal, replace `event_admin` with your chosen username and run this command once.

```cmd
php scripts/create-admin.php event_admin
```

Save the generated password in a password manager before closing the terminal. The command stores only a password hash and refuses to run if an administrator already exists. There is no default login.

#### Participant passwords and private backups

Use unique event passwords. In **Accounts**, the eye beside a participant reveals the password assigned by an administrator for 15 seconds, even after refreshing. Older accounts with only a hash show **Unavailable**. When participants change their password, the app removes the recoverable copy. Administrator passwords and participant-chosen passwords remain hashed.

New staff-assigned participant passwords use AES-256-GCM encryption. Enable PHP OpenSSL and give the PHP process write access to its private configuration directory. The first assignment generates `%USERPROFILE%\.hack4hnu\database.json.assigned.key`. With a custom `HNU_CONFIG_FILE`, append `.assigned.key` to that file path.

**Back up this key separately from the database.** Losing it prevents affected participants from signing in. Anyone with both the key and database can recover assigned passwords. Use HTTPS when accessing accounts over a network.

- Keep a private database export and the complete `storage/` folder. The public schema contains no event data.
- Restore the matching key next to the private database configuration before starting PHP on a replacement host. Restrict access to the server account.
- Never commit key files, database credentials, recovery notes, uploads, or database exports.

### Step 4. Install dependencies and build the UI

~~~cmd
cd frontend
npm ci
npm run build
cd ..
~~~

---

## Running the Platform (Windows CMD)

### Terminal 1. Start the PHP backend

From the repository root, run `php -S 127.0.0.1:8000 router.php`.

Open [the local app](http://127.0.0.1:8000). Keep the terminal open. PHP serves both the built UI and API, so Apache is optional.

Sign in with the administrator you created. An empty event is expected. Use **Accounts** to add staff and teams, then use the admin interface to add your own event content. No files from a previous event are required.

### Terminal 2. Start the React frontend for development

Leave PHP running. In a second terminal at the repository root, start Vite for live reload.

```powershell
cd frontend
npm run dev -- --host 127.0.0.1
```

Open [the development UI](http://127.0.0.1:5173). Vite forwards `/backend` requests to PHP on port 8000. Run `npm run build` in `frontend` to refresh the UI served directly by PHP.

### Network Access URLs

| View | URL |
| --- | --- |
| Built UI on the host | http://127.0.0.1:8000 |
| Development UI on the host | http://127.0.0.1:5173 |
| Trusted LAN test | `http://<HOST_IP>:5173` |

By default PHP accepts browser origins on `localhost` or `127.0.0.1` at ports 5173 and 8000. For a trusted LAN test, find the host IPv4 address with `ipconfig`. In the PHP terminal, replace the example address below with yours **before** starting PHP.

```cmd
set "HNU_ALLOWED_ORIGINS=http://192.168.1.20:5173"
php -S 127.0.0.1:8000 router.php
```

Run `npm run dev` in `frontend` without the loopback override. Use the exact browser origin, including scheme and port, with no trailing slash. Separate multiple origins with commas. Keep PHP and MySQL on loopback. The Vite proxy handles API requests. Use these development servers only for local testing.

---

## User Roles & Permissions

Public self-registration is strictly disabled to prevent unauthorized accounts during the event. Accounts are provisioned in advance by administrators.

| Role | Access Permissions | Interface |
| :--- | :--- | :--- |
| **Administrator** | Manage the event, accounts, teams, rankings, announcements, and monitoring | Admin Dashboard & SOC Console |
| **Participant** | View personal and team progress, rules, and announcements | Participant Dashboard |

---

## Troubleshooting

<details>
<summary><b>Backend communication errors</b></summary>

Start PHP from the repository root and open http://127.0.0.1:8000 directly. If the built UI is missing, run `npm run build` inside `frontend`. If only Vite fails, check that its proxy points to port 8000 and inspect the PHP terminal for errors.

</details>

<details>
<summary><b>Other laptops cannot connect</b></summary>

Check that both machines use the same private network. Confirm the host IPv4 address and check that Vite is listening on the LAN interface. Allow Node.js on the private network in Windows Firewall if needed.

</details>

### Laragon troubleshooting

| Symptom | Fix |
| --- | --- |
| MySQL fails to start because 3306 is busy | Stop Laragon's MySQL. Under **Menu → Preferences → Services & Ports**, set MySQL to `3307` and restart it. Match the port in HeidiSQL and PHP. Leave other Windows services running. |
| HeidiSQL shows `Access denied` or `using password: NO` | Check the saved session points to `127.0.0.1` on `3307`. Enter the password for that MySQL account if required. Save and reconnect. |
| Connection refused | Start MySQL. Run `Test-NetConnection 127.0.0.1 -Port 3307` in PowerShell to check whether the port is reachable. |
| Unknown database or missing tables | Verify that HeidiSQL shows tables under `hnu_ctf` on port 3307. For a fresh installation, follow the database setup above. |
| PHP reports `could not find driver` | Run `php --ini`, enable `pdo_mysql` in the active PHP configuration, restart PHP, and verify with `php -m`. |
| PHP command unavailable | Check the PHP version selected in Laragon, reopen Laragon Terminal, and run `php -v`. |

---

## Contributors

<a href="https://github.com/HNU-Falcon-Devs/HACK4HNU/graphs/contributors">
  <img src="https://contrib.rocks/image?repo=HNU-Falcon-Devs/HACK4HNU" alt="View Hack4HNU contributors on GitHub" />
</a>

### Developers


| Name    | Role                    |
| :---    | :---                    |
| Jailoy  | Database Manager        |
| ekzd    | Challenges Manager      |
| dexL    | Security Analyst        |
| sudo    | Accounts Manager        |
| Emzi    | Announcement & Rules    |
| Crispy  | System Display Operator |
| Alexs   | Evidence Collector      |

<div align="center">
  <strong>Powered by Falcon Devs</strong><br>
  <sub>College of Engineering and Computer Studies CTF Platform · Holy Name University</sub>
</div>
