# WCMS Interface Contract

## Scope and authority
Audience: Indonesian CS, VM, and assigned 3PL staff. Locale: Indonesian; preserve application timezone and stored date semantics.
The 11 November 2026 redesign brief authorizes presentation changes while preserving data, routes, permissions, validation, import/export formats, and workflow transitions.
Business behavior remains owned by routes/web.php, role middleware, Complaint policies/model, and ComplaintWorkflowService. This document does not redefine those rules.

## Canonical ownership
| Capability | Owner | Contract |
| --- | --- | --- |
| Shell and navigation | layout.blade.php + wcms-sidebar.css | Same geometry for all roles; only authorized menus are rendered. |
| Page heading | components/ui/page-heading.blade.php | Eyebrow, navy title, description, optional metadata and real actions. |
| Dashboard filter | components/ui/period-filter.blade.php | GET parameters preserve period/from/to; reset clears filter; export uses committed query. |
| Statistics | components/ui/stat-card.blade.php | Existing counts and destinations, shared sizes and status accents. |
| Form | Existing Blade forms + wcms-interface.js | Keep native field types, required constraints, names, CSRF, actions and old input. Existing server errors appear next to fields and first visible invalid field receives focus. |
| Select/date | Native select and date input | Browser/OS owns popup rendering, language and keyboard behavior. WCMS owns trigger styling. |
| Search and tables | Existing GET forms and pagination | Preserve committed filters, query semantics, scoped rows and export scope. Wide data scrolls within table. |
| Confirmations | Existing WCMS dialog in layout | Existing triggers and consequences retained; cancellation leaves form values intact. |
| Modal forms | Bootstrap modal | Existing submission handlers; close/Escape restores access to underlying page. |
| Feedback | Existing wcmsNotify and server flash messages | Preserve meaningful success/failure text and live regions. |
| Sidebar enhancement | wcms-interface.js | Drawer focuses close button, traps Tab, makes background inert, restores focus on close. Collapsed links have accessible names and tooltips. |

## Flows retained
- CS/VM manual intake → existing confirmation → server validation → existing success destination. Failed submission retains entered values.
- Import tab → existing upload and preview → existing commit; no new parsing or duplicate rules.
- VM verification/assignment, vendor acceptance/handling, review/revision, CS follow-up and final close continue through existing handlers and ticket identity.
- Assigned 3PL staff can append lightweight handling updates to the existing ticket while it is active. The status, note, actor, timestamp, and optional evidence remain separate history rows; they do not change complaint status or SLA. The formal VM review submission remains available as a secondary disclosure on the 3PL detail page.
- Vendor customer follow-up requests use the existing complaint and `customer_follow_ups` records. CS processes, saves, and explicitly sends the result; per-role read timestamps drive unread badges. These requests never create complaint tickets or pass through VM.
- Follow-up lists are role-scoped, searchable, filterable by status/vendor/date, and paginated. Selecting a ticket fills its Wahana waybill from that ticket. Communication entries remain available from the request detail and ticket activity timeline.
- Search/filter, details, monitoring and reports keep existing role/vendor/owner scoping.
- Monitoring & Bukti groups ticket/waybill identifiers and the last action/date without dropping data. Below 768px the same rows display as cards; every detail/update action remains available. Reopening the update modal clears the previous ticket's optional-action requirement and upload validity state.
- Profile/user/vendor edits use existing endpoints. Destructive confirmation and authorization remain in place.

## Accessibility and resilient presentation
Visible focus, semantic native controls, stable button geometry, reduced motion, readable titles, scoped overflow, accessible drawer and icon button names.
Do not disable browser validation or replace native selects during a visual-only task without a separate behavior decision.
Do not hide critical ticket/waybill data with ellipsis. Empty states must explain the result rather than inventing rows.

## Verification ownership
Browser scripts in tests/Browser use a separate SQLite fixture server. Never run prepare-ui.php against operational data.
Review-ui checks each page across five widths and measures heading contrast and overflow. Verify-interactions checks actual navigation, filtering, export, modal, validation recovery and manual submission.
UI-VERIFICATION.md records actual coverage and limitations; passing visual checks does not imply every historical backend test passes.
