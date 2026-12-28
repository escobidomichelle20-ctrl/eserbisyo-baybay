E-SERBISYO BAYBAY
E-Certificate Management System
===============================

Overview
--------
E-Serbisyo Baybay is a web-based barangay service portal for residents and
administrators in Baybay. It provides account access, household information,
document requests and certificate management, appointments, notifications,
payments, and administrative reports from a single system.

Main Features
-------------
Resident portal:
- Login and household-based resident account registration
- Resident profile, household members, and household information
- Barangay document requests and request status tracking
- Document fee and payment submission
- Appointments and resident notifications
- Portal highlights and system announcements

Administrator portal:
- Administrative dashboard and resident management
- Household management and document requests
- Document templates and certificate/letterhead settings
- Document fees and payment review
- Appointment and notification management
- Daily collections, monthly summaries, and document statistics
- Database backup and restore tools

Technology
----------
- PHP
- HTML, CSS, and JavaScript
- MySQL/MariaDB
- XAMPP/Apache

Project Locations
-----------------
- public/: public pages including login and registration
- resident/: resident portal pages
- admin/: administrator portal pages
- database/: database connection and SQL migrations
- api/: API client and server configuration
- assets/: stylesheets, scripts, and images
- uploads/: uploaded resident profiles and document templates

Setup Instructions
------------------
1. Install XAMPP and start Apache and MySQL.
2. Place or keep this project inside XAMPP's htdocs directory.
3. Open phpMyAdmin and create a database named eserbisyo_db.
4. Open database/db.php and confirm that the database settings match your
   local MySQL/MariaDB setup. The default is localhost, root, no password,
   and database eserbisyo_db.
5. Apply the SQL files in database/migrations/ in filename (date/name) order
   through phpMyAdmin or MySQL. db.php creates the base users and login_logs
   tables when the application connects, but the migration files are needed
   for the full system.
6. Visit:
   http://localhost/lab09_interactive_site_Espino/eserbisyo/

Accounts
--------
Residents register through the public registration page and use their House
Code, Household Password, and registered full name to log in.

Admin accounts must be created or managed by an existing administrator.
Use the admin account creation page only while signed in as an authorized
admin. Do not publish or commit database credentials or real personal data.

API Configuration
-----------------
The API configuration in api/config.php uses ESERBISYO_API_SECRET when set.
If it is not set, the application creates api/.api_secret.php automatically.
Keep this file private and exclude it from source-control repositories.

Notes
-----
- Uploaded files and backups should have appropriate folder permissions and
  should not be publicly accessible where sensitive.
- Back up the MySQL database and the uploads/ directory before restoring or
  moving the system.
- The application should be used on a local or properly secured server. An
  internet deployment requires HTTPS, secure credentials, restricted database
  access, and review of file-upload and backup permissions.

Group Members
-------------
Escobido, Michelle S.
Cursat, Adrian Paul
