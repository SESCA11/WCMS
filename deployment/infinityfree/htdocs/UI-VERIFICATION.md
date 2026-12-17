# WCMS UI verification — 11 November 2026

## Follow-up: Monitoring & Bukti 3PL
Reworked `resources/views/complaints/3pl-index.blade.php` and added route-scoped `public/css/3pl-monitoring.css` through the shared layout. Fixed overlapping sticky actions, a form/button class collision, crowded filter labels, and low-contrast update-modal heading. Combined ticket/waybill and latest-update cells preserve all displayed information; mobile uses the same rows as labeled cards. Modal reopening also resets the optional action and upload validity state.

`tests/Browser/verify-monitoring.cjs` passed at 1920, 1440, 1366, 1024, 768, 390 and 360px, including page/modal overflow, action positioning, heading colors, modal open/close/reset, no-results/reset, filtering, filtered Excel export, confirmation cancellation, and a real update with image evidence. The task-list page still renders and does not load the monitoring stylesheet; no JavaScript errors occurred. Screenshots and results: `storage/app/ui-review/monitoring/`.

Focused Laravel checks passed: 3 tests, 34 assertions (`test_monitoring_shows_update_modal_and_exports_only_filtered_vendor_tickets` and `ThreeplExcelWorkflowTest`). Blade compilation and the strict static audit passed. This follow-up did not rerun the full historical backend suite recorded below.

## Changes
- Shared navy sidebar/topbar and hamburger for CS, VM and 3PL; mobile close control, backdrop, focus trap, Escape, focus restoration, collapsed tooltips and remembered desktop state.
- Poppins, approved colors, uniform page titles, controls, cards, tables, modal styling and responsive spacing.
- Shared Blade page-heading, stat-card and period-filter components; shared topbar-title and account-menu partials.
- Updated dashboards, intake/edit/import preview, lists, monitoring, review/detail, reports/history, evidence, activity, user/vendor/SLA administration, notifications and profile templates.
- Explicit CSS layers separate Bootstrap defaults, retained page layouts and canonical WCMS components.
- Existing validation errors are associated with fields. Textareas grow with content.
- No route, backend, permission, field-name, status-transition or import/export implementation was changed by this redesign.

## Main implementation files
| Purpose | Files |
| --- | --- |
| Tokens and shared presentation | public/css/wcms-enterprise.css |
| Shell and hamburger | public/css/wcms-sidebar.css, resources/views/layout.blade.php |
| Framework cascade | public/css/wcms-vendors.css; existing loaded page styles enclosed in wcms-legacy layer |
| Shared components | resources/views/components/ui/{page-heading,period-filter,stat-card}.blade.php |
| Shared account/topbar | resources/views/partials/{account-menu,topbar-title}.blade.php |
| Accessibility and validation presentation | public/js/wcms-interface.js |
| Durable design/behavior contracts | DESIGN.md, UX-CONTRACT.md |

## Executed checks
| Check | Result |
| --- | --- |
| Chromium: 31 role/page combinations at 1920, 1440, 1366, 768, 390px | 155 checks passed; all HTTP 200; no page overflow, heading contrast below 4.5:1, or page JavaScript errors detected |
| 3PL closed-ticket detail at 1440 and 390px | No overflow; inspected rendered page |
| Sidebar at 1440, 390 and 360px for all roles | Collapse/expand persistence, visible close control, keyboard trap, background inertness, backdrop close and focus restoration passed |
| Profile/notification dropdown and mobile Escape for all roles | Passed |
| Period filter and Excel download for all roles | Passed |
| CS/VM input/import tabs and confirmation cancellation | Passed; entered values retained |
| CS/VM actual manual complaint creation with the same waybill | Both saved through existing endpoints |
| VM server validation failure and recovery | Inline error shown, existing input retained, corrected submission saved |
| VM user-edit modal | Open/close passed |
| 3PL handling → VM review → Final Close → history | Draft saved/reopened; handling submitted/read; final close and report visibility passed |
| Focused Laravel role, filter/export, vendor UI and list checks | 13 passed, 106 assertions |
| Full Laravel suite | 173 tests: 99 passed, 74 failed; 1,240 assertions |
| Comparison with saved pre-redesign views | The same 74 failed tests occur with the baseline views; no newly failing tests remain |
| Blade view cache | Passed |
| Vite production build | Passed |
| TypeScript noEmit | Passed |
| Shared JavaScript syntax | Passed |
| Premium static audit | 0 findings; helper coverage does not replace Blade/browser tests |

## Known limitations
The full backend suite is not green. Existing failures include expectations for older CSV templates, waybill uniqueness, fields/markup and workflow behavior. They were reproduced using saved earlier views and unchanged backend code. One test expecting the retired cs-ticket-heading class was migrated to the shared wcms-page-heading class; its ticket-count and data checks remain.

Browser testing used Chromium and disposable SQLite fixtures, not operational data. It does not certify every browser, device, file upload variant, network failure or business scenario. Native select/date popups and externally loaded Bootstrap/icons/Poppins retain their existing platform/network dependencies. Contrast checks measure rendered headings against computed ancestor backgrounds; screenshots were also inspected.

## Evidence and repeatability
Artifacts are in ignored storage/app/ui-review: results.json, interactions.json, workflow.json, screenshots, phpunit-final.xml, baseline.xml and targeted.xml.

Browser scripts live in tests/Browser. prepare-ui.php creates a fresh temporary SQLite database and refuses any other connection. Start a separate Laravel server on 127.0.0.1:8098 with APP_ENV=testing, DB_CONNECTION=sqlite, DB_DATABASE set to the returned file, SESSION_DRIVER=file, CACHE_STORE=array, MAIL_MAILER=array and QUEUE_CONNECTION=sync. Set WCMS_PLAYWRIGHT to an installed Playwright module directory if it is not locally available, then run review-ui.cjs, verify-interactions.cjs and verify-workflow.cjs in that order. The workflow script closes fixture ticket 3; recreate fixtures before repeating it.

No fixtures, migrations or seeds were applied to the configured operational database. The temporary browser server was stopped after verification.
