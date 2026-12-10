# BARCOM · Barangay Complaint Management System

BARCOM is an Information Systems capstone for managing barangay complaints in Dasmariñas, Cavite. Its PHP application supports complaint intake, categorization, department assignment, case tracking, and reporting. AI-assisted categorization requires separate configuration.

## Local setup

- Use PHP 8 or later, Composer, MySQL or MariaDB, and a local PHP-capable server.
- Run `composer install` from the project root to restore PHPMailer.
- Create a local `barcom` database and set the connection in `config/config.php`. Import `database/01_structure.sql` followed by `database/02_reference_data.sql`.
- Review the numbered SQL migrations for features beyond the base schema. Apply the relevant scripts in order and read their headers before running them. Script `15_fresh_start.sql` deletes data and is a maintenance utility.
- Open `index.php` through the local server. To exercise staff workflows, provision a local test account with the appropriate role. This source bundle includes no accounts or complaint records.
