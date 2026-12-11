# InfinityFree Production Deployment Checklist

**Deployment status: not yet verified on the live website.** Complete this
checklist after uploading the application and configuring the InfinityFree
account. Do not treat syntax checks or a successful file upload as proof that
the site is working.

## 1. Prepare the files

- [ ] Keep a private backup of the current production files and database before
  replacing anything. Do not delete database tables or records as part of this
  deployment.
- [ ] Upload the application to the document root shown by the InfinityFree
  panel (commonly `htdocs`). Preserve the existing structure and exact spelling
  of paths:
  - Root PHP entry points and handlers, including `index.php`, `db.php`,
    `connect.php`, `book.php`, login/registration pages, and ticket handlers.
  - `admin/`, `assets/`, `config/`, `includes/`, and `uploads/`.
  - Upload `config/.htaccess` so the private database config is not web
    accessible.
- [ ] Preserve the existing `uploads/payments/esewa_qr.png` and
  `uploads/payments/bank_qr.png` files, along with any posters and user-uploaded
  assets required by the production database.
- [ ] Do **not** upload `.git/`, development-only folders such as
  `cleanup_review/`, SQL backup snapshots, temporary files, or credentials.
  The example config is optional; the populated `config/database.local.php`
  must be uploaded separately if environment variables are unavailable.
- [ ] Compare the uploaded files with the local project. Linux hosting is
  case-sensitive; do not rename files or folders to different casing.

## 2. Configure MySQL credentials

- [ ] In the InfinityFree control panel, create/select the MySQL database and
  database user, and grant that user access to the selected database.
- [ ] Copy the **exact** MySQL hostname, database name, and username from the
  panel, including account prefixes. Use port `3306` unless the panel specifies
  otherwise. Do not assume the host is `localhost`.
- [ ] If the host supports environment variables, set `DB_HOST`, `DB_PORT`,
  `DB_NAME`, `DB_USER`, and `DB_PASS`. Environment values override values in
  the local config.
- [ ] Otherwise, copy `config/database.local.example.php` to
  `config/database.local.php`. Fill in its `host`, `port`, `database`,
  `username`, and `password` values privately, then upload the new file to
  `config/`. It is Git-ignored and must never be committed or shared.
- [ ] Confirm a direct browser request to
  `/config/database.local.php` is denied (HTTP 403). If it displays source or
  content, remove the file from public access and correct the web-server rule
  before continuing.
- [ ] Confirm MySQLi is enabled for the selected PHP version. The app creates
  one shared MySQLi connection through `db.php` and `config/database.php`.

## 3. Verify the imported database

- [ ] In phpMyAdmin, select the exact database configured above and confirm the
  intended project schema and existing records are present.
- [ ] Confirm the tables used by the app exist with the expected columns and
  exact spelling/case. Commonly used tables include `users`, `admins`,
  `movies`, `bookings`, `movie_ratings`, `notifications`,
  `user_movie_wishlist`, and `booking_seat_reservations`.
- [ ] Confirm existing production data is intact. Do not import every SQL file
  in the repository: choose the correct database export for this deployment,
  and do not import historical snapshots from `cleanup_review/`.
- [ ] Review any migration before running it. The files in
  `database/migrations/` are not an automatic production migration process.
  Back up the database first and do not run destructive statements.
- [ ] The password-reset flow creates its reset tables if missing; confirm the
  database user has the necessary privileges, or create those tables through
  the reviewed application schema process.

## 4. Set PHP and required extensions

- [ ] Select PHP 8.2 if it is available in the hosting panel. The project was
  syntax-checked locally with PHP 8.2; still test the exact version selected
  for the hosted account.
- [ ] Check that `mysqli` is enabled. `fileinfo` is needed for profile-image
  and payment-upload validation.
- [ ] Enable/check `curl` for the AI/chat integrations. Check `openssl` and
  outbound stream connections if password-reset email will use TLS SMTP.
- [ ] Confirm the host permits the file-upload sizes used by the application;
  profile images are limited by the app to 5 MB.

## 5. Check paths, uploads, sessions, and time

- [ ] Keep `admin/`, `assets/`, `config/`, `includes/`, and `uploads/` at their
  expected locations under the app root. Root compatibility routes are still
  used by links and forms.
- [ ] Confirm `uploads/`, `uploads/payments/`, and poster directories exist and
  are writable by PHP as needed. Use the host’s normal owner/group permissions;
  do not use world-writable `777` permissions.
- [ ] Verify poster, QR, and uploaded-image URLs load with exact filename case.
  The QR paths currently used are `uploads/payments/esewa_qr.png` and
  `uploads/payments/bank_qr.png`.
- [ ] Enable HTTPS for the domain before relying on secure session cookies.
  `includes/session.php` configures the cookie’s `secure` flag based on the
  HTTPS request. Confirm login persists across requests and logout clears the
  session.
- [ ] Confirm displayed booking dates and times use Nepal time
  (`Asia/Kathmandu`) after deployment.

## 6. Configure email and review security

- [ ] For password-reset email, configure either environment variables
  `SMTP_HOST`, `SMTP_PORT`, `SMTP_ENCRYPTION`, `SMTP_USERNAME`,
  `SMTP_PASSWORD`, `SMTP_FROM_EMAIL`, and `SMTP_FROM_NAME`, or the matching
  `smtp_*` keys in `config/database.local.php`.
- [ ] Use the SMTP provider’s exact settings. The current defaults are port
  `587` and TLS; the supported encryption values are `tls`, `ssl`, and `none`.
  Confirm InfinityFree and the SMTP provider permit outbound connections on
  the selected port.
- [ ] Do not put database, SMTP, or API secrets in tracked files, public
  documentation, chat, or error output. Keep `display_errors` disabled on
  production and review the host’s PHP error log instead.
- [ ] Confirm `config/database.local.php` is excluded from Git and denied by
  `config/.htaccess`. Use a database user limited to this application database.
- [ ] Phone verification has no SMS delivery integration configured in the
  current project. If phone OTP is a required production feature, configure an
  SMS provider and complete an end-to-end test before advertising that feature.

## 7. Test the live site before declaring deployment complete

Use the live HTTPS URL and a dedicated test account where possible. Avoid
real payments and do not delete or alter existing customer records.

- [ ] Home page loads without a database connection error or visible PHP
  warnings.
- [ ] Now Showing, Coming Soon, movie details, posters, and showtimes render.
- [ ] Customer registration, login, logout, and session persistence work.
- [ ] Admin login and dashboard load with an existing authorized admin account.
- [ ] Seat availability, seat selection, booking submission, ticket
  confirmation, booking history, and admin ticket verification work.
- [ ] eSewa and bank QR images load; payment screenshot upload and review work
  without submitting a real payment.
- [ ] Password-reset request and reset link delivery work using the configured
  SMTP service. Test phone OTP separately only after SMS delivery is integrated.
- [ ] Profile-image and payment uploads succeed, and resulting files are
  readable from their expected URLs.
- [ ] Check PHP/server logs and browser console/network errors after these
  tests. Resolve errors before considering the deployment complete.

**Completion gate:** Mark deployment successful only after the checks above
have been run against the live website and its configured InfinityFree
database. A local PHP syntax check, repository push, or successful FTP upload
alone does not verify production.
