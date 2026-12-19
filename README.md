# PSM Core

- **Contributors:** faospark
- **Requires at least:** 6.0
- **Tested up to:** 6.8
- **Requires PHP:** 8.1
- **Stable tag:** 2026.12
- **License:** GPLv3 or later
- **License URI:** https://www.gnu.org/licenses/gpl-3.0.html
- **Tags:** admin, core-functionality, dark-mode, custom-login, dashboard, optimization

Core functionality plugin for the Philippine Society for Microbiology (PSM) WordPress site.

## Features

- **Markup & Performance Optimizations** — Clean markup, relative URLs, asset query string removal, and JS handling (`pcore-cleanmarkup.php`, `pcore-relativeurls.php`, `pcore-removestrings.php`, `pcore-javascript.php`).
- **WordPress Enhancements** — Menu edits, custom shortcodes, plugin helpers, and widget visibility conditions (`pcore-enhancements.php`, `pcore-menuedits.php`, `pcore-shortcodes.php`, `pcore-plugin-helpers.php`, `pcore-widget-conditions.php`).
- **Dark Admin Theme & Custom Login** — Merged from PSM Dark, including inline CSS, setup logic, custom login styling, and the Quick Actions dashboard (`pdark-inlinecsshead.php`, `pdark-setup-logic.php`, `pdark-custom-login.php`, `pdark-dashboard.php`).

## Installation

1. Upload the `psm-core` folder to `wp-content/plugins/` (or install the `.zip` via **Plugins > Add New > Upload Plugin**).
2. If upgrading from older setups, deactivate legacy **PSM Dark** and **PSM Tardigrade** plugins first.
3. Activate **PSM Core** from the WordPress Plugins screen.

## License

GNU General Public License v3.0 or later — see https://www.gnu.org/licenses/gpl-3.0.html.
