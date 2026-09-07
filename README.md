<div align="center">

# DearMenu

**Enterprise-Grade SaaS QR Menu Builder**

A production-ready digital menu platform built for restaurants, cafes, bars, and hotels. Restaurant owners create and manage beautiful mobile menus; customers scan a QR code and order directly from their phone — no app download required.

---

[![PHP](https://img.shields.io/badge/PHP-8.2-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-8.0-4479A1?style=for-the-badge&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-3.x-06B6D4?style=for-the-badge&logo=tailwind-css&logoColor=white)](https://tailwindcss.com/)
[![License](https://img.shields.io/badge/License-MIT-000000?style=for-the-badge)](LICENSE)
[![Deploy](https://img.shields.io/badge/Deploy-FTP-green?style=for-the-badge)](#deployment)

[Live Demo](https://dearmenu.com/cafe-mocha) · [Quick Start](#-quick-start) · [Architecture](#-architecture) · [Features](#-features) · [API Reference](#-api-reference)

</div>

---

## Overview

DearMenu is a self-hosted SaaS platform that eliminates the need for paper menus and third-party ordering apps. It provides:

- A **menu builder** with drag-and-drop, live preview, and image upload
- A **customer-facing mobile menu** with premium card-based design
- A **POS system** for in-house staff order management
- **QR code generation** with customizable branding for each table
- **Real-time order tracking** with status pipeline (Pending → Confirmed → Preparing → Ready → Completed)
- **WhatsApp/Telegram integration** for direct order transmission

| Stakeholder | Capabilities |
|---|---|
| **Restaurant Owner** | Dashboard, menu builder, QR codes, settings, analytics |
| **Staff (POS)** | Take orders in-house, manage order status, real-time updates |
| **Customer** | Browse menu, view photos, add to cart, order via WhatsApp |

---

## Features

### Menu Builder
- **Drag & drop** reordering for categories and items (SortableJS)
- **Live phone preview** — real-time visualization on the dashboard as you edit
- **Image upload** with client-side validation (format, size) and error modals
- **Bulk operations** — toggle availability, rename, reorder
- **Veg / Non-veg indicators** with visual badges
- **Sort order persistence** — custom ordering saved to database

### Customer-Facing Mobile Menu (`/slug`)
- **Premium card-based layout** with food photography
- **DM Serif Display** serif typography for elegant presentation
- **Theme-aware styling** — gradients, accent colors, decorative elements per restaurant
- **Floating cart** with frosted glass design and smooth transitions
- **WhatsApp / Telegram integration** — orders sent directly to the owner
- **Category navigation** with sticky pill-based filter bar
- **Fully responsive** — optimized for phones, tablets, and desktops
- **SEO-optimized** — JSON-LD structured data, Open Graph, Twitter Cards, canonical URLs, sitemap.xml

### Point of Sale (POS)
- **Category filter** with instant item grid
- **Photo-rich item cards** for quick visual identification
- **Split layout** — menu grid + order panel side by side
- **Mobile drawer** for cart on small screens
- **One-tap order submission** via WhatsApp/Telegram

### Orders Dashboard
- **Real-time status pipeline** — Pending → Confirmed → Preparing → Ready → Completed
- **Filter tabs** with live count badges
- **AJAX-powered** — no page reloads on status changes
- **Status badges** with distinct color coding per state
- **Order deletion** with confirmation

### QR Code Generator
- **Dynamic QR codes** with customizable frames (Rounded / Square)
- **Table-specific QR codes** — one per table with table number embedding
- **Downloadable** as PNG for print
- **Logo overlay** — restaurant logo centered on QR code
- **Theme-aware colors** — QR code matches restaurant branding

### Settings & Profile
- **Logo upload** with preview and error handling
- **6 theme presets** + custom hex color picker
- **Currency symbol** configuration per restaurant
- **Promotional banner** management with enable/disable toggle
- **Menu link** with copy-to-clipboard functionality

### Authentication & Onboarding
- **Secure login** with `password_hash()` / `password_verify()` (bcrypt)
- **Google OAuth** integration
- **Two-step registration** — restaurant info → menu preferences
- **Session-based** authentication with CSRF protection
- **Automatic slug generation** — `{shop-name}-{city}` from registration data

### Enterprise SEO
- **JSON-LD structured data** — Restaurant + Menu schema
- **Open Graph & Twitter Cards** — full social sharing metadata
- **Dynamic sitemap.xml** — auto-generated from restaurant slugs
- **robots.txt** — proper crawl directives
- **Canonical URLs** — prevent duplicate content
- **Custom error pages** — 403, 404, 500 with branded design
- **HSTS, CSP, X-Frame-Options** — enterprise security headers

---

## Tech Stack

| Layer | Technology | Purpose |
|---|---|---|
| **Language** | PHP 8.2 | Strict types, named arguments, enums |
| **Database** | MySQL 8.0 / MariaDB 10.4+ | PDO Singleton, prepared statements |
| **Frontend** | Tailwind CSS 3.x (CDN) | Utility-first CSS framework |
| **JavaScript** | Vanilla JS + SortableJS | No framework dependencies |
| **QR Generation** | Client-side canvas rendering | Zero server overhead |
| **Fonts** | Google Fonts (DM Serif Display, Inter) | Typography system |
| **Icons** | Inline SVG | Zero icon library dependencies |

### Architecture Decisions

- **Zero dependencies** — no Composer, no npm, no framework. Pure PHP + vanilla JS. Instant setup.
- **Server-rendered** with AJAX enhancements for real-time interactions
- **PDO Singleton pattern** — single database connection, prepared statements everywhere
- **Progressive enhancement** — works without JS, better with it
- **File-based uploads** — no cloud storage dependency, simple deployment
- **CDN-first** — Tailwind CSS served from CDN, no build step required

---

## Quick Start

### Prerequisites

- PHP 8.2 or higher
- MySQL 8.0+ / MariaDB 10.4+
- Apache with `mod_rewrite` enabled (or Nginx with rewrite rules)

### Installation

```bash
# Clone the repository
git clone https://github.com/Omar-khecharem/DearMenu.git
cd DearMenu

# Create the database
mysql -u root -e "CREATE DATABASE dearmenu CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"

# Import the schema
mysql -u root dearmenu < public/schema.sql

# Configure database credentials
# Edit public/config/database.php with your MySQL credentials

# Start the development server
cd public
php -S localhost:8000 index.php
```

Open [http://localhost:8000](http://localhost:8000) in your browser.

### Demo Account

```
Email:    demo@dearmenu.com
Password: password123
Slug:     cafe-mocha
```

### Environment Variables

Configure in `public/config/app.php` or via environment:

| Variable | Default | Description |
|---|---|---|
| `APP_NAME` | `DearMenu` | Application name |
| `APP_ENV` | `production` | `production` or `development` |
| `APP_DEBUG` | `false` | Enable debug mode |
| `APP_URL` | `https://dearmenu.com` | Base URL |
| `DB_HOST` | `127.0.0.1` | MySQL host |
| `DB_PORT` | `3306` | MySQL port |
| `DB_NAME` | `dearmenu` | Database name |
| `DB_USER` | `root` | MySQL user |
| `DB_PASS` | (empty) | MySQL password |

---

## Project Structure

```
DearMenu/
├── public/                          # Web root (document root)
│   ├── index.php                    # Central router + slug resolver
│   ├── login.php                    # User authentication
│   ├── register_step1.php           # Onboarding: restaurant info
│   ├── register_step2.php           # Onboarding: menu preferences
│   ├── dashboard.php                # Live preview dashboard with phone mockup
│   ├── menu_builder.php             # Full CRUD menu editor + live preview
│   ├── pos.php                      # Point of Sale system
│   ├── orders.php                   # Order management dashboard
│   ├── qr_code.php                  # QR code generator with customization
│   ├── settings.php                 # Restaurant settings & branding
│   ├── public_menu.php              # Customer-facing mobile menu (/slug)
│   ├── _pos_order_panel.php         # POS order panel partial
│   ├── config/
│   │   ├── app.php                  # Application configuration
│   │   └── database.php             # PDO Singleton database connection
│   ├── auth/
│   │   └── google/                  # Google OAuth integration
│   │       ├── config.php
│   │       ├── redirect.php
│   │       └── callback.php
│   ├── uploads/
│   │   ├── logo/                    # Restaurant logos
│   │   └── menu/                    # Menu item images
│   ├── .htaccess                    # Apache rewrite rules + security headers
│   ├── robots.txt                   # Crawler directives
│   ├── sitemap.xml                  # Dynamic sitemap (PHP-generated)
│   ├── manifest.json                # PWA manifest
│   ├── 403.html                     # Custom 403 error page
│   └── 500.html                     # Custom 500 error page
├── .htaccess                        # Root rewrite rules
├── schema.sql                       # Database schema (7 tables, indexes)
├── update.sql                       # Migration scripts
├── deploy_ftp.py                    # FTP deployment script
├── .gitignore
└── README.md
```

---

## Database Schema

```
┌─────────────────────────────────────────────────────────────┐
│                      DATABASE SCHEMA                        │
├─────────────────────────────────────────────────────────────┤
│                                                             │
│  users ──────────┐                                         │
│                  │ 1:1                                      │
│  restaurants ────┤                                         │
│                  │                                          │
│  categories ─────┤─── menu_items                           │
│                  │                                          │
│  orders ─────────┤                                         │
│                  │                                          │
│  tables ─────────┤─── qr_codes                             │
│                  │                                          │
└─────────────────────────────────────────────────────────────┘
```

### Tables

| Table | Purpose | Key Features |
|---|---|---|
| `users` | Authentication accounts | Email/password, Google OAuth |
| `restaurants` | Restaurant profiles | Slug (unique), theme, currency, logo, promo |
| `categories` | Menu categories | Sortable, restaurant-scoped |
| `menu_items` | Menu items | Price, veg flag, image, availability, sort order |
| `orders` | POS & online orders | JSON items, status pipeline, timestamps |
| `tables` | Physical tables | Table number, QR code linking |
| `qr_codes` | Generated QR codes | Table-specific, downloadable |

### Entity Relationships

```
users (1) ──── (1) restaurants
restaurants (1) ──── (N) categories
restaurants (1) ──── (N) menu_items
categories (1) ──── (N) menu_items
restaurants (1) ──── (N) orders
restaurants (1) ──── (N) tables
restaurants (1) ──── (N) qr_codes
```

---

## API Reference

All endpoints accept `POST` with `application/x-www-form-urlencoded` or `multipart/form-data`. All mutations require a valid session and CSRF token.

### Menu Builder

| Action | Method | Parameters | Response |
|---|---|---|---|
| `add_category` | POST | `category_name` | `{ok, id, name}` |
| `delete_category` | POST | `category_id` | `{ok}` |
| `rename_category` | POST | `category_id, name` | `{ok}` |
| `add_item` | POST | `item_category, item_name, item_portion, item_price, item_veg` | `{ok, id, name, portion, price, veg}` |
| `edit_item` | POST | `item_id, name, portion_info, price, is_veg` | `{ok, name, portion, price, veg}` |
| `delete_item` | POST | `item_id` | `{ok}` |
| `toggle_available` | POST | `item_id` | `{ok}` |
| `upload_image` | POST | `item_id, image` (file) | `{ok, url}` |
| `save_order` | POST | `categories_order, items_order, moves` | `{ok}` |

### Orders

| Action | Method | Parameters | Response |
|---|---|---|---|
| `update_status` | POST | `order_id, status` | `{ok}` |
| `delete_order` | POST | `order_id` | `{ok}` |
| `create_order` | POST | `items, table_number, notes` | `{ok, id}` |

### Settings

| Action | Method | Parameters | Response |
|---|---|---|---|
| `upload_logo` | POST | `logo` (file) | `{ok, url}` |
| `remove_logo` | POST | — | `{ok}` |
| `update_theme` | POST | `theme_color` | `{ok, color}` |
| `update_profile` | POST | `restaurant_name, address, phone_number, ...` | Redirect |

### QR Code

| Action | Method | Parameters | Response |
|---|---|---|---|
| `upload_logo` | POST | `logo` (file) | `{ok, url}` |

---

## Design System

### Theme Presets

| Name | Hex | Use Case |
|---|---|---|
| Forest | `#046A38` | Organic, health-focused |
| Terracotta | `#C85A32` | Italian, Mediterranean |
| Charcoal | `#2B2B2B` | Modern, upscale |
| Wine | `#722F37` | Bistro, fine dining |
| Ocean | `#1D5D9B` | Seafood, coastal |
| Amber | `#C68B59` | Bakery, brunch |

### Typography

| Element | Font | Weight | Size |
|---|---|---|---|
| Menu headings | DM Serif Display | 400 | 18px |
| Card titles | DM Serif Display | 400 | 18px |
| Body text | Inter | 400-800 | 12-22px |
| UI elements | Inter | 500-700 | 11-14px |

### Card Design

```
┌──────────────────────────────────────────┐
│  ┌──────────┐  Item Name                 │
│  │          │  ─── decorative line       │
│  │  Image   │  Portion info              │
│  │  150px   │                            │
│  └──────────┘  ₹ Price    [ Add + ]     │
└──────────────────────────────────────────┘
```

---

## Security

| Layer | Implementation |
|---|---|
| **SQL Injection** | PDO prepared statements with parameter binding |
| **XSS Prevention** | `htmlspecialchars()` on all user output |
| **CSRF Protection** | Token-based validation on all POST mutations |
| **Session Security** | Server-side sessions with configurable lifetime |
| **File Uploads** | Extension whitelist (jpg, png, webp, gif) + size limit (2-5MB) |
| **Password Hashing** | bcrypt via `password_hash()` / `password_verify()` |
| **HTTP Headers** | HSTS, CSP, X-Frame-Options, X-Content-Type-Options |
| **Secrets Management** | Credentials in config files, excluded from git via .gitignore |

---

## Performance

| Metric | Approach |
|---|---|
| **Zero dependencies** | No npm, no Composer, no framework overhead |
| **CDN assets** | Tailwind CSS served from CDN, no build step |
| **Lazy loading** | Images use `loading="lazy"` attribute |
| **AJAX operations** | No full page reloads for CRUD operations |
| **Compression** | Gzip/deflate via .htaccess |
| **Browser caching** | Aggressive caching for static assets (1 year) |
| **Minimal footprint** | Single PHP file per page, ~900 lines max |

---

## Deployment

### Hostinger (Current Production)

```bash
# Deploy via FTP
python deploy_ftp.py
```

The deploy script uploads the `public/` directory to Hostinger via FTP.

### Manual Deployment

1. Upload `public/` contents to your web server's document root
2. Create the MySQL database and import `schema.sql`
3. Configure `public/config/database.php` with your credentials
4. Ensure `mod_rewrite` is enabled (Apache)
5. Set proper permissions on `public/uploads/` directory

### Apache Configuration

The included `.htaccess` handles:
- HTTPS enforcement
- Clean URL routing (`/slug` → `public_menu.php`)
- Security headers (HSTS, CSP, X-Frame-Options)
- Gzip compression
- Browser caching
- Sensitive file blocking

---

## Browser Support

| Browser | Status |
|---|---|
| Chrome 90+ | Full support |
| Firefox 88+ | Full support |
| Safari 14+ | Full support |
| Edge 90+ | Full support |
| Mobile Safari (iOS 14+) | Optimized |
| Chrome Android | Optimized |

---

## Roadmap

- [ ] Multi-language support (i18n)
- [ ] Real-time WebSocket order updates
- [ ] Stripe/Razorpay payment integration
- [ ] Restaurant analytics dashboard
- [ ] Multi-branch management
- [ ] Customer loyalty program
- [ ] Email/SMS order notifications
- [ ] Menu scheduling (breakfast/lunch/dinner)
- [ ] Inventory tracking
- [ ] Staff role management (admin, chef, waiter)

---

## Contributing

1. Fork the repository
2. Create your feature branch (`git checkout -b feature/amazing-feature`)
3. Commit your changes (`git commit -m 'feat: add amazing feature'`)
4. Push to the branch (`git push origin feature/amazing-feature`)
5. Open a Pull Request

### Commit Convention

This project follows [Conventional Commits](https://www.conventionalcommits.org/):

```
feat:     New feature
fix:      Bug fix
docs:     Documentation changes
style:    Code style changes (formatting, no logic change)
refactor: Code refactoring
perf:     Performance improvement
test:     Adding or updating tests
chore:    Build process or auxiliary tool changes
```

---

## License

This project is licensed under the MIT License — see the [LICENSE](LICENSE) file for details.

---

<div align="center">

**Built with precision for restaurant owners who deserve a beautiful digital presence.**

[![GitHub](https://img.shields.io/badge/GitHub-Omar--khecharem-181717?style=for-the-badge&logo=github)](https://github.com/Omar-khecharem)

</div>
