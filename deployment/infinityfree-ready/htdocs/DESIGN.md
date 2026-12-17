# WCMS Design Context

## Product and direction
WCMS is an Indonesian logistics complaint workspace for CS, VM, and 3PL.
The user-approved redesign brief (11 November 2026) replaces role-specific themes with one clean corporate interface.
Only menus, permissions, statistics, and operational content vary by role. Keep the Wahana logo, existing routes, field names, status labels, and backend workflows.

## Canonical visual tokens
Runtime ownership: the single `:root` token block in `public/css/wcms-enterprise.css`.
This document records the approved values; shared CSS and Blade components consume the runtime variables.

| Token | Value |
| --- | --- |
| Font | Poppins, system fallback |
| Navy / secondary navy | #142B50 / #1B3763 |
| Primary / accent blue | #2858C7 / #3B82F6 |
| Canvas / surface / border | #F4F7FC / #FFFFFF / #E3EAF4 |
| Text / secondary / muted | #172B4D / #64748B / #94A3B8 |
| Success / warning / danger / info | #16A36A / #E9A23B / #DC4545 / #2996D3 |
| Card / control radius | 16px / 10px |
| Page / section / card spacing | 32px / 24px / 16px |
| Sidebar / collapsed sidebar | 272px / 80px |
| Topbar | 80px desktop, 76px mobile |

Page titles: 28px/700, 26px mobile. Section titles: 19px/700. Body: 14px.
Descriptions and labels: 13px. Table headings: 12px; cells: 13px; metadata: 11–12px.
Navy titles belong on light surfaces. Sidebar text stays light, with navy text on the white active item.
Semantic badge text uses darker accessible variants of status colors on pale backgrounds.

## Component ownership and cascade
- `wcms-vendors.css` declares the framework layer before the legacy layer.
- Existing page layouts are contained in `@layer wcms-legacy`.
- `wcms-sidebar.css` owns the shell, topbar, navigation, hamburger, drawer, and account geometry.
- `wcms-enterprise.css` owns tokens, typography, shared controls, tables, surfaces, and responsive spacing.
- `3pl-monitoring.css` owns only the Monitoring & Bukti content layout. It consumes the shared tokens and controls; it is loaded only for the `3pl.monitoring` route. Table actions stay in normal flow, and the same ticket rows become labeled cards below 768px.
- `resources/views/components/ui/` owns page headings, period filters, and statistic cards.
- `resources/views/partials/account-menu.blade.php` and `topbar-title.blade.php` are shared by all roles.
- `public/js/wcms-interface.js` owns drawer focus, collapsed navigation tooltips, textarea growth, and presentation of existing validation errors.

No new role-specific theme overrides or unscoped heading colors. Avoid additional `!important`; the hidden attribute and reduced-motion rules are deliberate exceptions. Do not load the retired `sidebar-toggle.css` shell implementation alongside the canonical one.

## Responsive rules
Four dashboard statistic columns when space permits, two below 1200px, one below 420px.
Below 768px, navigation becomes a modal drawer with backdrop, close button, focus management, and Escape support.
Keep wide tables inside their scroll container. Never hide body overflow to conceal a broken layout.
Native select and date popups remain browser/OS-owned; triggers follow WCMS styling.
Fonts and Bootstrap/icon resources retain their existing external CDN dependencies.

## Verification
See `UI-VERIFICATION.md` for executed checks, evidence, and known pre-existing test failures.
Behavioral ownership and unchanged business contracts are recorded in `UX-CONTRACT.md`.
