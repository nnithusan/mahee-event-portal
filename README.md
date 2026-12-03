# 🎉 Mahee Event Solutions — Event Services Marketplace

A multi-vendor marketplace for household function services (decor, catering, party rentals, DJ, photography, transport and more). Customers browse vendors and send requests; vendors manage their products; an admin runs the whole platform.

**Live site:** https://gtaeventsolution.com

## Three portals

| Portal | What it does |
|---|---|
| **Customer** | Browse categories and vendors, view decor models, design a custom setup, add to cart, send event requests, leave reviews and feedback |
| **Vendor** | Register, manage profile, add/edit products, manage photo gallery, view dashboard |
| **Admin** | Dashboard and reports, manage requests, vendors, customers, decor models, feedback and site settings |

## Highlights
- Email confirmations and admin alerts with **PHPMailer** (Gmail SMTP)
- Review links sent by email using one-time tokens
- Image uploads with protected upload folder
- Mobile-friendly design with motion/animation effects
- Config and include folders blocked from direct web access

## Tech stack
PHP · MySQL (PDO) · JavaScript · HTML/CSS · PHPMailer · Apache · Hosted on InfinityFree

## Run locally
1. Copy the project into `htdocs` (XAMPP)
2. Copy `config/db.example.php` → `config/db.php` and fill in your database values
3. Copy `config/mail_config.example.php` → `config/mail_config.php` and add a Gmail App Password
4. Open `http://localhost/mahee-event-portal/customer/index.php`

## Author
**Nithusan** — [github.com/nnithusan](https://github.com/nnithusan)
