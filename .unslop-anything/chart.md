# Chart

Stack: PHP 8+ (strict_types=1), MariaDB/MySQL 3NF, vanilla CSS (`assets/css/style.css`, `dashboard.css`, `account.css`), vanilla ES6 JS (`assets/js/`, `landlord/properties.js`), local XAMPP Apache
Platforms: web (desktop + mobile web viewports down to 320px)
Visits: on

## Top tasks
1. Discover verified boarding houses and apartments near Antique Province campuses/towns (`index.php` -> `#featured-listings` or `?browse=1` finder + map/route preview -> `property.php`).
2. Manage active student lease, monthly rent/receipts, and maintenance tickets (`student/dashboard.php`, `student/billing.php`, `student/maintenance.php`) or manage landlord rooms, vacancies, photos, leases, and permits (`landlord/dashboard.php`, `landlord/properties.php`, `landlord/rooms.php`).
3. Administer property/permit verification and user accounts (`admin/dashboard.php`, `admin/users.php`).

## Users and context
University students (University of Antique campuses, St. Anthony's College) and working residents across 18 Antique municipalities browsing mostly on phones and laptops, plus local landlords and portal admins managing records on desktop and mobile browsers.

## Brand
- Color: Warm Ivory canvas `#f7f5ef` + Deep Forest Pine `#14452f` / `#0f3323` (`assets/css/style.css` `:root`), paired with Deep Pine dark mode `#080f0b` / `#34d399` (`:root[data-theme="dark"]`).
- Type: Plus Jakarta Sans (`--display`) for headings, prices, and brand; Inter (`--sans`) for body copy and controls, with `tabular-nums` on rates, counts, and tables.
- Keep: Warm Ivory & Deep Forest Pine architectural landing hero + floating pill search bar, 3-card Featured Listings, 4-card Why Choose Dayon, 4-column Deep Forest footer; sticky header blur (`.site-header`) and native `<dialog>::backdrop` blur (`style.css`, `account.css`).
- Style: Custom Dayon Warm Ivory & Deep Forest Pine web design system, 2026-12-02

## Accepted
- No "What Our Users Say" testimonial section on Home: user explicitly requested excluding it, 2026-12-02.
- No "Where do you plan to stay?" selector block on Home (`index.php`): user explicitly requested removing it from Home while keeping location filtering on the finder view (`?browse=1`), 2026-12-02.
- Single-line top-right notifications with 5-second auto-dismiss, hover/focus pause, zero duplicates, and no `×` close button (`includes/flash.php`, `assets/js/main.js`, `assets/css/style.css`): user explicitly requested no `×` button and 5s auto-dismiss, 2026-12-02.
- Consolidated `More filters` popover in `.finder-top-row` (`includes/finder_view.php`): user explicitly requested removing the third quick-filter chip row, 2026-12-02.
- Active-lease tenant sidebar mode (`includes/portal_header.php`, `student/dashboard.php`): user explicitly requested hiding redundant discovery/request menus when a student already holds an active lease, 2026-12-02.
- No university/campus shortcut card grid inside "Choose a location" (`includes/finder_view.php`): user explicitly removed `.popular-places-grid` for cleaner location UX while retaining search, municipality/barangay/radius dropdowns, and GPS, 2026-12-02.
- No Admin Amenities & Areas management screen (`admin/catalogs.php` retired): landlords supply property/room amenities directly and Antique municipalities/barangays are already built-in; user explicitly removed it from Admin, 2026-12-03.

## Off limits
- Backend security/DB contracts: `declare(strict_types=1)`, `e()`, parameterized PDO, `require_post()` CSRF, `finfo` upload verification, `media.php` access control, strict `script-src 'self'` CSP, and the 9 verification gates in `tests/verify_system.php`.
- Git remotes and destructive SQL: never `git push`, drop tables, or alter live data without explicit user approval.
