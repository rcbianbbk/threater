# Project structure

```text
admin/
  bookings/       Ticket verification page implementation
  customers/      Admin customer profile implementation
  dashboard/      Admin dashboard implementation
  movies/         Duplicate review and showtime management
assets/
  css/
  images/
  js/
config/
  app.php
  database.php    Database connection and runtime schema setup
customer-facing PHP entry points remain at the project root for URL compatibility
database/
  legacy/
  migrations/
includes/          Shared templates, session, and mail helpers
uploads/           Existing user and payment uploads; keep existing paths intact
docs/
```

Root `dashboard.php` and `db.php`, plus root `admin_*.php` routes, are compatibility entry points. Admin pages in `admin/` are grouped by feature, while static assets and existing uploads retain their current public paths.

The root contains additional customer and admin action endpoints that are still linked throughout the application. They remain in place until their route, form, API, and filesystem dependencies can be migrated together and tested.
