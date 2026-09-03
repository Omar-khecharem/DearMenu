<div align="center">

# DearMenu

**Professional SaaS QR Menu Builder for Restaurants, Cafes & Bars**

[![PHP](https://img.shields.io/badge/PHP-8.2-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-8.0-4479A1?style=flat-square&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-3.x-06B6D4?style=flat-square&logo=tailwind-css&logoColor=white)](https://tailwindcss.com/)
[![License](https://img.shields.io/badge/License-MIT-green?style=flat-square)](LICENSE)

A complete, production-ready digital menu platform. Restaurants create beautiful mobile menus; customers scan a QR code and order from their phone.

[Live Demo](http://localhost:8000) • [Features](#features) • [Quick Start](#quick-start) • [Architecture](#architecture) • [API Reference](#api-reference)

</div>

---

## What is DearMenu?

DearMenu is a self-hosted SaaS application that lets restaurant owners create, manage, and share digital menus via QR codes. Customers scan a QR code with their phone camera and land on a beautifully designed, mobile-optimized menu — no app download required.

### Core Value Proposition

| For Owners | For Customers |
|---|---|
| Dashboard with real-time order management | Beautiful, fast mobile menu experience |
| QR code generation for tables | One-tap ordering via WhatsApp/Telegram |
| POS system for in-house staff | Visual menu with food photography |
| Full menu builder with live preview | No app install — just scan & browse |
| Theme customization (6 presets + custom hex) | Works on any device, any browser |

---

## Features

### Menu Builder
- **Drag & drop** category and item management
- **Live phone preview** — see changes in real-time as you edit
- **Image upload** with client-side validation (format, size) and error modals
- **Bulk operations** — toggle availability, reorder, rename
- **Veg / Non-veg indicators** for Indian restaurant standards

### Customer-Facing Menu (`/slug`)
- **Premium card-based layout** with food photography
- **Serif typography** (DM Serif Display) for an elegant feel
- **Theme-aware styling** — gradients, accent colors, decorative elements
- **Floating cart** with frosted glass design
- **WhatsApp / Telegram integration** — orders sent directly to the owner
- **Responsive** — works flawlessly on phones, tablets, and desktops

### POS (Point of Sale)
- **Category filter** with instant item grid
- **Photo-rich item cards** for quick identification
- **Split layout** — menu grid + order panel side by side
- **Mobile drawer** for cart on small screens
- **One-tap order submission** via WhatsApp/Telegram

### Orders Dashboard
- **Real-time status updates** — Pending → Confirmed → Preparing → Ready → Completed
- **Filter tabs** with live count badges
- **AJAX-powered** — no page reloads on status changes
- **Status badges** with distinct color coding per state

### QR Code Generator
- **Dynamic QR codes** with restaurant branding
- **Table-specific QR codes** — one per table
- **Downloadable** as PNG for print
- **Responsive sidebar** with preview and download

### Settings & Profile
- **Logo upload** with drag & drop, preview, and error modal
- **6 theme presets** + custom hex color picker
- **Currency symbol** configuration
- **Promotional banner** management
- **Menu link** with copy-to-clipboard

### Authentication & Onboarding
- **Secure login** with `password_hash()` / `password_verify()`
- **Two-step registration** — restaurant info → menu preferences
- **Session-based** authentication with middleware guards

---

## Tech Stack

| Layer | Technology |
|---|---|
| **Language** | PHP 8.2 (strict types, named arguments, enums) |
| **Database** | MySQL 8.0 / MariaDB 10.4+ via PDO Singleton |
| **Frontend** | Tailwind CSS 3.x (CDN), vanilla JavaScript (no frameworks) |
| **QR Generation** | Custom canvas-based QR code renderer |
| **Server** | PHP built-in dev server / Apache / Nginx |

### Design Decisions

- **No framework** — zero dependencies, instant setup, full control
- **Server-rendered** with AJAX enhancements for real-time feel
- **CSS utility-first** via Tailwind — fast iteration, consistent design
- **Progressive enhancement** — works without JS, better with it
- **Security-first** — PDO prepared statements, `htmlspecialchars()` everywhere, CSRF considerations

---

## Quick Start

### Prerequisites
- PHP 8.2+
- MySQL 8.0+ / MariaDB 10.4+
- Composer (optional, for autoloading)

### Installation

```bash
# Clone the repository
git clone https://github.com/Omar-khecharem/dearmenu.git
cd dearmenu

# Create the database
mysql -u root -e "CREATE DATABASE dearmenu CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"

# Import the schema
mysql -u root dearmenu < schema.sql

# Configure database credentials (edit config/database.php)
# Default: root / no password

# Start the development server
cd public
php -S localhost:8000 index.php
```

Open [http://localhost:8000](http://localhost:8000) in your browser.

### Demo Account

```
Email:    demo@dearmenu.com
Password: password123
Slug:     starbucks-india
```

---

## Project Structure

```
dearmenu/
├── public/                     # Web root (document root)
│   ├── index.php               # Router + slug resolver
│   ├── login.php               # Authentication
│   ├── register_step1.php      # Onboarding: restaurant info
│   ├── register_step2.php      # Onboarding: preferences
│   ├── dashboard.php           # Live preview dashboard
│   ├── menu_builder.php        # Full CRUD menu editor + live preview
│   ├── pos.php                 # Point of Sale system
│   ├── orders.php              # Order management dashboard
│   ├── qr_code.php             # QR code generator
│   ├── settings.php            # Restaurant settings & branding
│   ├── public_menu.php         # Customer-facing mobile menu
│   ├── _pos_order_panel.php    # POS order panel partial
│   ├── config/
│   │   └── database.php        # PDO Singleton
│   ├── uploads/
│   │   ├── logo/               # Restaurant logos
│   │   └── menu/               # Menu item images
│   └── .htaccess               # Apache rewrite rules
├── schema.sql                  # Database schema (7 tables)
├── .gitignore
└── README.md
```

---

## Database Schema

```sql
restaurants          # Restaurant profiles, themes, settings
├── users            # Auth accounts (1:1 with restaurants)
├── categories       # Menu categories (sortable)
├── menu_items       # Items with price, veg flag, image, availability
├── orders           # POS & online orders with JSON items
├── tables           # Restaurant tables for QR codes
└── qr_codes         # Generated QR code records
```

### Key Columns

| Table | Column | Type | Purpose |
|---|---|---|---|
| `restaurants` | `theme_color` | `VARCHAR(20)` | Preset name or custom hex |
| `restaurants` | `logo_url` | `VARCHAR(500)` | Uploaded logo path |
| `menu_items` | `image_url` | `VARCHAR(500)` | Food photo path |
| `menu_items` | `is_available` | `TINYINT(1)` | Toggle without delete |
| `orders` | `status` | `ENUM` | pending/confirmed/preparing/ready/completed/cancelled |

---

## API Reference

All endpoints accept `POST` with `application/x-www-form-urlencoded` or `multipart/form-data`.

### Menu Builder

| Action | Parameters | Response |
|---|---|---|
| `add_category` | `category_name` | `{ok, id, name}` |
| `delete_category` | `category_id` | `{ok}` |
| `rename_category` | `category_id, name` | `{ok}` |
| `add_item` | `item_category, item_name, item_portion, item_price, item_veg` | `{ok, id, name, portion, price, veg}` |
| `edit_item` | `item_id, name, portion_info, price, is_veg` | `{ok, name, portion, price, veg}` |
| `delete_item` | `item_id` | `{ok}` |
| `toggle_available` | `item_id` | `{ok}` |
| `upload_image` | `item_id, image` (file) | `{ok, url}` or `{ok:false, err}` |

### Orders

| Action | Parameters | Response |
|---|---|---|
| `update_status` | `order_id, status` | `{ok}` |
| `delete_order` | `order_id` | `{ok}` |

### Settings

| Action | Parameters | Response |
|---|---|---|
| `upload_logo` | `logo` (file) | `{ok, url}` or `{ok:false, err}` |
| `update_profile` | `restaurant_name, address, phone_number, ...` | Redirect with flash |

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

- **Headings:** DM Serif Display (Google Fonts)
- **Body:** Inter (Google Fonts)
- **UI:** System font stack via Tailwind

### Card Design Language

```
┌──────────────────────────────────┐
│  [Image]  Title (serif, bold)    │
│  150px    ─── decorative line    │
│           Subtitle (portion)     │
│           ₹ Price (theme color)  │
│                    [Add] button  │
└──────────────────────────────────┘
```

---

## Security

- **Prepared statements** — all queries use PDO parameter binding
- **Output encoding** — `htmlspecialchars()` on all user output
- **Session management** — server-side session with `session_start()`
- **File upload validation** — extension whitelist + size limit (5MB)
- **No secrets in code** — database credentials in config, excluded from git

---

## Performance

- **Zero dependencies** — no npm, no Composer autoload (pure PHP)
- **CDN assets** — Tailwind CSS served from CDN
- **Lazy loading** — images use `loading="lazy"`
- **AJAX operations** — no full page reloads for CRUD
- **Minimal footprint** — single PHP file per page, ~900 lines max

---

## Browser Support

| Browser | Status |
|---|---|
| Chrome 90+ | ✅ Full support |
| Firefox 88+ | ✅ Full support |
| Safari 14+ | ✅ Full support |
| Edge 90+ | ✅ Full support |
| Mobile Safari | ✅ Optimized |
| Chrome Android | ✅ Optimized |

---

## Contributing

1. Fork the repository
2. Create your feature branch (`git checkout -b feature/amazing-feature`)
3. Commit your changes (`git commit -m 'Add amazing feature'`)
4. Push to the branch (`git push origin feature/amazing-feature`)
5. Open a Pull Request

---

## License

This project is licensed under the MIT License — see the [LICENSE](LICENSE) file for details.

---

<div align="center">

**Built with care for restaurant owners who deserve a beautiful digital presence.**

</div>
