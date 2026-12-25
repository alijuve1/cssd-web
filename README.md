# CSSD Instrument Tracking — Web and Backend

A PHP/MySQL prototype for tracking medical instrument processing
and collection between CSSD, hospital departments, and primary
healthcare centres.

## Features

- Role-based workflows
- Instrument requests and status tracking
- Readiness notifications
- Collection confirmation and records
- PHP endpoints supporting the companion mobile application

## Technologies

PHP and MySQL, with a React Native and Expo companion mobile app
maintained separately.

## Project Status

Personal academic prototype demonstrated in a local development
environment. Not deployed for clinical use.

Selected components were submitted as an individual Computer
Science graduation project.

## Local Setup

1. Install XAMPP with PHP 8.2 and MariaDB/MySQL support.
2. Place the website files in a folder under XAMPP's htdocs.
3. Create a separate database for the application.
4. Import database/schema.sql, followed by database/seed.sql.
5. Copy config.example.php to config.php and enter your local
   database connection settings.
6. Provision an initial administrator with role_id 1 and a password
   hash generated using PHP password_hash(). No default account
   or automated administrator setup is included.

config.php is excluded from Git.

The schema and role seed were successfully imported into a
separate local test database. The seed includes roles only;
departments and demonstration accounts require separate setup.

## Account Security

- New and changed passwords are hashed.
- Updated account pages use prepared database queries.
- Updated browser forms validate CSRF tokens.
- Account creation and editing require an administrator.
- Inactive accounts cannot sign in.

Local checks passed for:

- Account creation and web login
- Incorrect-password rejection
- Password changes and old-password rejection
- Account editing
- Inactive-account rejection and reactivation
- Staff access restrictions on account creation and editing
- Mobile login endpoint success and failure responses

Existing plaintext passwords are not supported by the updated
login code.

## Limitations

This is an academic prototype, not a production-ready clinical
system. Other endpoints require further security review,
particularly mobile API authentication and authorization.

The installed APK has not been retested against the updated backend.

## Author

Ali Alsubaie

## Screenshots

Screenshots show demonstration data.

### Login

![Login page](screenshots/login.png)

### Dashboard

![CSSD dashboard overview](screenshots/dashboard-overview.png)

### Urgent Request

![Urgent instrument request](screenshots/urgent-request.png)

### Request Details

![Request details and status timeline](screenshots/request-details.png)

### Status Update

![Update sterilization status](screenshots/update-status.png)

## Companion Mobile App

[View the React Native and Expo mobile app](https://github.com/alijuve1/cssd-mobile)