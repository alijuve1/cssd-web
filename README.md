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

## Project status

Personal academic prototype demonstrated in a local development
environment. Not deployed for clinical use.

Selected components were submitted as an individual Computer
Science graduation project.

## Configuration

config.php contains local database settings and is excluded from Git.
config.example.php provides placeholder settings.

Database setup and installation instructions are being prepared.
The included SQL files have not yet been verified as a complete
database schema.

## Author

Ali Alsubaie
## Screenshots

### Login
![Login page](screenshots/login.png)

### Dashboard
![CSSD dashboard overview](screenshots/dashboard-overview.png)

### Urgent request
![Urgent instrument request](screenshots/urgent-request.png)

### Request details
![Request details and status timeline](screenshots/request-details.png)

### Status update
![Update sterilization status](screenshots/update-status.png)

## Companion Mobile App

[View the React Native and Expo mobile app](https://github.com/alijuve1/cssd-mobile)