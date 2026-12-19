# DearMenu

**Proprietary QR menu and restaurant ordering platform**

DearMenu is a PHP/MySQL web application for restaurants, cafes, bars, hotels, and dessert or juice businesses. It lets restaurant owners manage their menu, generate table QR codes, receive orders, and run an in-house point of sale. Customers browse a mobile-first menu and send orders directly through the restaurant's preferred ordering channel.

---

> ## Proprietary Notice — All Rights Reserved
>
> **NO PERMISSION IS GRANTED. NO ONE IS AUTHORIZED TO USE THIS PROJECT.**
>
> This repository, including its source code, templates, styles, scripts, images, database schema, documentation, and all related materials, is proprietary and confidential.
>
> No person or organization may use, access, run, copy, reproduce, modify, adapt, translate, merge, publish, distribute, sublicense, sell, rent, host, deploy, reverse engineer, or create derivative works from any part of this project, in whole or in part, for any purpose, without the prior written authorization of the copyright owner.
>
> Viewing or receiving a copy of this repository does not grant any license or any other right. Any unauthorized use is strictly prohibited. See [LICENSE](LICENSE).

---

## Overview

| Area | Purpose |
|---|---|
| Menu builder | Create categories and menu items, upload photos, set prices, sizes, availability, and badges |
| Customer menu | Mobile-first public menu at `/{restaurant-slug}` with cart and direct ordering |
| Point of Sale | Staff-facing order entry with table selection and order tickets |
| Orders dashboard | Track and update orders through a status pipeline |
| QR codes | Generate downloadable table QR codes with restaurant branding |
| Settings | Manage branding, theme, currency, contact details, promotions, reviews, and order options |
| Admin | Platform-level administration panel |
| Onboarding | Account registration, Google sign-in, and restaurant setup |

---

## Current Features

### Menu Builder

- Category and menu item CRUD with drag-and-drop ordering
- Live mobile preview while editing
- Image upload with validation and preview
- Veg / Non-veg indicators and filters
- Bestseller and Chef recommended flags
- Available / unavailable toggles
- S / M / L sizes with per-size pricing
- Category-wide size presets saved automatically, defaulting to **All -> S/M/L**
- Default menu seeding based on restaurant place type
- Automatic descriptions and portion/calorie metadata for default menu items
- Default Non-Veg item coverage for every menu category
- Search, category management, and AJAX inline updates

### Customer-Facing Menu (`/{slug}`)

- Responsive layout for phones, tablets, and desktop screens
- Card-based menu with category navigation and filters
- Portion and calorie information displayed under each item name
- Item descriptions, photos, prices, and S/M/L size selection
- Veg / Non-Veg and other menu preference support
- Bestseller and Chef recommended badges
- Floating cart and item detail sheet
- Order submission through the configured channel (such as WhatsApp)
- Server-side filtering and menu APIs
- SEO metadata, Open Graph, Twitter Cards, JSON-LD, canonical URLs, and dynamic sitemap

### Point of Sale and Orders

- Side-by-side menu and order panel on desktop
- Mobile order drawer
- Table-aware order tickets
- Order status pipeline: Pending -> Confirmed -> Preparing -> Ready -> Completed
- AJAX updates without page reloads
- Order filtering, counts, source tracking, order type, and payment fields
- Multiple restaurants supported in the database schema

### QR Codes

- Table-specific QR code generation
- Downloadable PNG output
- Custom frames, colors, and logo overlay
- Branding matched to the restaurant theme

### Settings and Branding

- Restaurant profile and contact details
- Logo upload and removal
- Theme presets and custom accent colors
- Currency configuration
- Promotional banner settings
- Google Maps URL
- Restaurant reviews and ads management
- Order type and auto-accept settings
- Public menu link with copy-to-clipboard support

### Authentication and Onboarding

- Email/password accounts with bcrypt password hashing
- Google OAuth sign-in when configured through environment variables
- Two-step registration: restaurant details, then menu preferences
- Automatic unique slug generation
- Session authentication and CSRF protection
- Separate admin login and admin panel

### Menu Data Defaults

- Default catalogs for cafes, restaurants, hotels, bars, ice cream shops, and juice corners
- Every default item receives a portion/calorie label and description
- Existing menu records receive missing portion and description metadata through a backfill routine
- Existing database items were migrated to include S/M/L sizes by default
- New items created from the builder have S/M/L sizes enabled by default unless explicitly disabled

---

## Tech Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.2+ |
| Database | MySQL 8.0+ / MariaDB 10.4+ |
| Frontend | HTML, Tailwind CSS (CDN), vanilla JavaScript |
| Menu builder sorting | SortableJS |
| QR generation | Client-side canvas rendering |
| Icons and fonts | Inline SVG, Google Fonts |
| Deployment | Apache with `mod_rewrite` (or compatible rewrite rules) |

### Architecture

- Server-rendered PHP pages with AJAX enhancements
- PDO singleton connection with prepared statements
- No Composer or npm build step is required for the production pages
- File-based image uploads under `public/uploads/`
- Environment-variable overrides for sensitive configuration
- Progressive enhancement: core menu browsing works without complex client frameworks

---

## Project Layout

```text
DearMenu/
├── public/                         # Production web root
│   ├── index.php                   # Router and slug resolver
│   ├── login.php                   # Owner authentication
│   ├── register_step1.php          # Onboarding: restaurant information
│   ├── register_step2.php          # Onboarding: menu preferences and loader
│   ├── dashboard.php               # Owner dashboard and live preview
│   ├── menu_builder.php            # Menu management interface
│   ├── pos.php                     # Point of Sale
│   ├── _pos_order_panel.php        # POS order panel partial
│   ├── orders.php                  # Orders dashboard
│   ├── qr_code.php                 # QR code generator
│   ├── settings.php                # Restaurant settings
│   ├── public_menu.php             # Customer-facing menu
│   ├── admin.php                   # Platform admin panel
│   ├── menu_api.php                # Menu API endpoint
│   ├── assets/                     # Local CSS and JavaScript helpers
│   ├── auth/google/                # Google OAuth endpoints/configuration
│   ├── config/
│   │   ├── app.php                 # Application configuration
│   │   ├── auth.php                # Authentication helpers/configuration
│   │   ├── database.php            # PDO connection
│   │   ├── default_menu.php        # Default catalogs, metadata, and seeding
│   │   ├── locales.php             # Translation strings
│   │   ├── menu.php                # Menu data helpers
│   │   └── schema.php              # Runtime schema compatibility helpers
│   ├── migrations/                 # Incremental SQL migrations
│   ├── uploads/                    # Logos, item photos, default menu images
│   ├── .htaccess                   # Rewrites, headers, caching, compression
│   ├── robots.txt
│   ├── sitemap.xml / sitemap.xsl
│   ├── manifest.json
│   ├── schema.sql                  # Base database schema
│   ├── favicon.svg
│   ├── 403.html / 500.html
│   └── ...
├── config/                         # Legacy root-level configuration scaffold
├── src/                            # Legacy root-level application scaffold
├── views/                          # Legacy views
├── composer.json
├── LICENSE                         # Proprietary / All Rights Reserved
└── README.md
```

The production application is deployed from the contents of `public/`. Legacy root-level files are retained for repository history and are not part of the active public web root.

---

## Configuration

Sensitive values must be provided by the hosting environment. Never commit real database passwords, OAuth secrets, API keys, FTP credentials, or verification tokens.

| Variable | Default | Description |
|---|---|---|
| `APP_NAME` | `DearMenu` | Application name |
| `APP_ENV` | `production` | Environment name |
| `APP_DEBUG` | `false` | Enables debug output when true |
| `APP_URL` | `https://dearmenu.com` | Public base URL |
| `DB_HOST` | `127.0.0.1` | MySQL host |
| `DB_PORT` | `3306` | MySQL port |
| `DB_NAME` | `dearmenu` | Database name |
| `DB_USER` | `root` | Database user |
| `DB_PASS` | empty | Database password |
| `GOOGLE_CLIENT_ID` | empty | Google OAuth client ID |
| `GOOGLE_CLIENT_SECRET` | empty | Google OAuth client secret |
| `GOOGLE_REDIRECT_URI` | `https://dearmenu.com/api/auth/google/callback` | Google OAuth callback |

Configuration files in the repository use environment-variable lookups with safe local defaults. Production credentials must be set on the server side.

---

## Database

The base schema is in `public/schema.sql`. Core tables:

| Table | Purpose |
|---|---|
| `users` | Owner/staff authentication accounts |
| `restaurants` | Restaurant profile, slug, branding, menu settings |
| `categories` | Menu categories, scoped to a restaurant |
| `menu_items` | Products, prices, descriptions, images, sizes, badges |
| `tables` | Physical tables used by POS and QR codes |
| `orders` | POS and online orders with status pipeline and metadata |
| `restaurant_ads` | Promotional ad records |
| `restaurant_reviews` | Guest reviews and ratings |

Apply incremental changes from `public/migrations/` in filename order after the base schema. The migration set covers:

- Auto-load settings
- Menu item sort order
- Order source
- Order type and payment
- Restaurant region
- Item S/M/L sizes and bestseller flag
- Google Maps URL
- Menu experience settings
- Chef recommended flag

---

## Internal Deployment Notes

These notes are for the project owner only and do not grant deployment or usage rights to anyone else.

1. Serve the contents of `public/` as the website document root.
2. Import `public/schema.sql`, then apply pending files from `public/migrations/`.
3. Set database and Google OAuth environment variables in the hosting panel.
4. Enable Apache `mod_rewrite`.
5. Ensure `public/uploads/` is writable by PHP.
6. Keep credentials out of Git and out of public web-accessible files.
7. Verify admin pages redirect unauthenticated visitors to the login page.

The included `public/.htaccess` handles:

- HTTPS enforcement where supported
- Clean slug routing to `public_menu.php`
- Security headers such as HSTS, CSP, X-Frame-Options, and nosniff
- Gzip/deflate compression
- Static asset caching
- Blocking access to sensitive files and directories

---

## Security and Data Handling

- Prepared statements with parameter binding for database access
- Output escaping with `htmlspecialchars()` for HTML contexts
- CSRF validation on state-changing requests
- Server-side sessions with configurable lifetime
- Password hashing with `password_hash()` / `password_verify()`
- Upload extension whitelist and file size limits
- Security headers in `.htaccess`
- User uploads and runtime credentials excluded from version control
- Repository copies sanitized so production secrets are not stored in Git

If a secret is ever exposed, rotate it immediately on the server and in the relevant provider console.

---

## License

**Proprietary — All Rights Reserved.**

Copyright (c) 2026 Omar Khecharem / DearMenu.

No permission is granted to use, copy, modify, distribute, deploy, host, sublicense, sell, or otherwise exploit this project or any part of it. See [LICENSE](LICENSE) for the full notice.

---

**Owner:** [Omar Khecharem](https://github.com/Omar-khecharem)
