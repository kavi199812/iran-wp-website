# قاصدک & فروشگاه شوک — WordPress Website

Persian (`fa_IR`, RTL) WordPress website featuring the **Shok Store Grand Shopping & Prize Campaign (کمپین بزرگ خرید و جوایز فروشگاه شوک)** custom raffle plugin and Woodmart Child theme customizations.

## What Is Tracked in This Repository
- `wp-content/plugins/shok-raffle-campaign/` — Custom Shok Store Raffle Campaign plugin (Bronze/Silver/Gold showcase, interactive store map, AJAX card registration & duplicate blocker, status checker, WP Admin dashboard, CSV export, random draw & winner publisher, multi-gateway Iranian SMS engine).
- `wp-content/themes/woodmart-child/` — Full Persian (`fa_IR`) localization for WoodMart & WooCommerce frontend UI, global `Vazirmatn` typography, and warm brand-matched page title styling.
- `wp-content/uploads/` — Optimized WebP campaign posters (FA/EN), prize visuals, and brand photography.

## Important: `wp-config.php` & Database
- **`wp-config.php` is intentionally excluded via `.gitignore`** so database credentials and security keys are never leaked and local/live environments do not overwrite each other.
- Database content (Elementor pages, WooCommerce settings, and `wp_shok_raffle_*` tables) is **not** stored in Git — use **WPvivid Backup & Migration** (or SQL export/import) when migrating database changes between local and Hostinger live.
