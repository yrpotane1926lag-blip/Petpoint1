# PetPoint

PetPoint is a PHP and MySQL pet adoption management system.

## Requirements

- PHP 8.1+ with MySQLi, OpenSSL, and the PHP mail extensions enabled
- MySQL or MariaDB
- Composer
- Apache or another PHP-capable web server

## Local setup with XAMPP

1. Place the project in `C:\xampp\htdocs\CODE !`.
2. Start Apache and MySQL in XAMPP.
3. From the project folder run `composer install`.
4. Open `http://localhost/CODE%20!/index.php`. The application initializes its database tables on first load.
5. Set `PETPOINT_ADMIN_EMAIL` and `PETPOINT_ADMIN_PASSWORD` in the Apache/PHP environment before first loading the app to create the initial administrator account. If the database already exists, promote an administrator account directly in the database using a securely generated password hash.

## SMTP configuration

Copy `.env.example` values into the environment used by Apache. Set the SMTP username, password, and sender address. For Gmail, use a Google App Password as `PETPOINT_SMTP_PASSWORD`; never commit real credentials.

New email/password accounts must enter a six-digit one-time code sent to their email before signing in. Codes expire after 10 minutes and allow up to five attempts. Configure SMTP before testing signup or resending a code.

## Google sign-in

Create a Web OAuth client in Google Cloud Console, add `http://localhost` as an authorized JavaScript origin, and set `PETPOINT_GOOGLE_CLIENT_ID` in Apache. For a deployed site, add its HTTPS origin and use the deployed environment's client ID. The server verifies Google ID token signatures and claims before creating or signing in a user.

## Pet photos

Uploaded pet photos are stored in `uploads/pets/`. This folder is excluded from Git so local uploads and personal data are not published.

## Deployment

This application requires a PHP runtime and MySQL-compatible database. Static hosting alone does not run this PHP backend.

### Railway

1. Push the project to GitHub and create a Railway service from that repository.
2. Add a Railway MySQL service and reference its `MYSQLHOST`, `MYSQLPORT`, `MYSQLDATABASE`, `MYSQLUSER`, and `MYSQLPASSWORD` variables in the PHP service. The app initializes its tables when it first connects.
3. Add the SMTP settings and `PETPOINT_ADMIN_EMAIL`, `PETPOINT_ADMIN_PASSWORD`, and `PETPOINT_GOOGLE_CLIENT_ID` as Railway service variables. Do not commit real credentials.
4. Add the deployed HTTPS domain to the Google OAuth client's authorized JavaScript origins.
5. Use persistent storage for `uploads/pets/` if administrators need uploaded pet photos to survive redeployments.
