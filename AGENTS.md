# Auction backend instructions

- The app is in `auction-backend`: Laravel 5.4 with PHP 7.1. `auction-backend/laravel` is an unused framework skeleton. PHP 7.1 and Laravel 5.4 are out of support: use them locally only.
- Run the tests with Docker, from `auction-backend`:
  1. `docker build -f Dockerfile.test -t auction-backend-test .`
  2. `docker run --rm --network none auction-backend-test`
- The tests use an in-memory SQLite database, synthetic data and no network.
- Database settings come from `.env`. Never put a host, user or password in `config/database.php`.
- `end_date_time` is stored as text in the form `YYYY-MM-DD HH:mm`. Keep two-digit minutes, because queries compare the text.
- Class names must match file names exactly. A wrong case works on Windows but fails on Linux.
