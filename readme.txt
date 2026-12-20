=== PSM Core ===
Contributors: faospark
Tags: admin, core-functionality, dark-mode, custom-login, dashboard, optimization
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 2026.12.4
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

This is a core functionality plugin that enhances the wp experience. Heavily inspired by Roots plugin, this aims to fix certain problems that wordpress innately has.

== Installation ==
download from source drive update and install

== Frequently Asked Questions ==
What is this Plugin again ?
This is a core functionality plugin that is needed to maximize the tardigrade theme specifically made for Philsocmicro

== Changelog ==
= 2026.12.4 =
* Added Philsoc SVG Icons showcase page (`pcore-icons`) loading all 113 symbols from `add-ons/icons.svg` with search filter, Copy `[ic]`, Copy ID, Copy SVG buttons, and usage guide
* Added Flush Search button (`admin_post_pcore_rebuild_search_index`) to rebuild the theme's local Lunr search index
* Moved Flush Search and OPcache tiles into the main Actions grid in Quick Actions
* Added Warning: Redundant Plugins Active section with Deactivate buttons to the Plugin Report page
* Fixed dark-mode CodeMirror editor background, gutter, and scrollbar filler styling

= 2026.12.3 =
* Added OPcache dashboard submenu page (`psm-opcache`) and Quick Actions tile for `PSM_OPcache_Dashboard`
* Improved Relative URL Scanner to ignore bare home URLs (without a path after the domain slash)
* Fixed `preg_replace()` delimiter escaping warning (`\#`) in `pcore_relurl_pattern()`
* Displayed the Relative URL Scanner empty-results message inline in the main body using the active target domain
* Updated dark admin Query Monitor and notifications styling

= 2026.12.1 =
* Added instant client-side search filter for Installed Plugins (replaces slow admin-ajax.php search) and unpaginated admin list tables
* Fixed icon button replacement to handle both `<input>` and `<button>` elements for bulk actions (e.g. Apply)
* Adjusted `#plugin-information-footer` height and flex alignment so the Install Now button is no longer clipped
* Updated About page wrappers, dark theme tab navigation colors, and column padding overrides

= 2026.12 =
* Merged dark admin theme, custom login, and quick-actions dashboard from psm-dark
* Added Google SMTP configuration via `phpmailer_init` (with Postfix sendmail fallback)
* Added dark theme support for various WordPress components and plugins

= 2022.02 =
* Added remove attachments pages 

= 2021.12 =
* Removed redundancies 

= 2020.12 =
* Removed Fonts and pushed it to dash

= 2020.08 =
* moved force js to footer
* added compatibility with query monitor
* removed useless code

= 2020.02 =
* Added Css class on menu
* Moved back Back to top script
* Moved Fontawesome here and upgraded to 5.12.1

= 2019.11 =
* added function to replace certain texts in the admin

= 2019.5 =
* removed and transffered Dark Dashboard Code to PSM Dark Plugin
* Added assets folder to contain icon
* Introduction of readme.txt in the plugin bundle

= 2019.4 =
* revised and change version remover for assets
* Removed Custom dahsboard and moved to PSM Dark Plugin
* added silence is golden file.

== Upgrade Notice ==
Must disable PSM Dark and PSM Tardigrade before activating