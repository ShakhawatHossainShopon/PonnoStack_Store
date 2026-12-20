# PonnoStack Store (`v1.0.0`)

Main E-Commerce Frontend & PHP/MySQL Storefront for **ponnostack.shop**, powered by `ponnostack_store_agent`.

## Phase 1 Setup (Localhost XAMPP)
1. Import `database.sql` into MySQL (`ponnostack_store_db`).
2. Configure `PONNOSTACK_STORE_PUSH_URL=http://localhost/PonnoStack_Store/api/sync_catalog.php` in `ponnostack_store_agent/.env`.
3. Run `python cli.py sync` in `ponnostack_store_agent` and open `http://localhost/PonnoStack_Store/`.

## Release Logs
- **v1.0.0 (2026-12-20):** Phase 1 PHP/MySQL schema (`products`, `sync_logs`), `api/sync_catalog.php` receiver, and Ranked Catalog Inspector (`index.php`).
