# System Release Notes & Patch Updates

All notable updates, fixes, improvements, and changes across the Records Management System (RMS) are documented here.

## [DCS v1.2.2] - 2027-01-02
### Added
- **Controlled Copy Request Workflow**: Added end-to-end Controlled Copy Requests for offices and Document Controllers/RFIU—offices can request copies directly from **Office Intake → Copy Requests** or their **Masterlist** (with reason/custom reason and optional incident report attachment), while RFIU reviews, approves/rejects, prints the official request log, and releases copies under **Monitoring → Copy Requests**, backed by an Admin governance toggle, notifications, and full backup/restore support.
- **40-Column Custom Report Builder & Masterlist Notes**: Added a shared 40-column Custom Report builder and exporter (Preview, Excel, and PDF) under **Generate Report → Others** with multi-select **Document Type** filter pills and official CSPC Masterlist letterhead formatting; added an optional **Masterlist Note** field across Register/Edit and Masterlist/Custom exports, plus **Source Office** clustering and sorting in Masterlist reports.
- **Calendar Non-Working Day Exclusions & Working-Hours Notice**: Added an **Exclude from working days** toggle to DCS Calendar events (auto-enabled for existing Suspensions) so holidays and excluded events are automatically respected across both **DCS** and **DTS** working-hours/working-day calculations and Document Registration, and displayed the active working-hours notice inside the Floating Calendar.
- **Selectable Paper Sizes for Distribution & Retrieval Print Preview**: Added a paper-size selector (**Letter / Short**, **A4**, **Folio / Long**, **Legal**) directly inside the Distribution & Retrieval print preview modal on Register and Edit.
- **Self-Contained Campus Isolation & Configurable Program Duration**: Added Admin Governance support for self-contained colleges/campuses (e.g., Buhi Campus) so their GE/PE/NSTP courses stay isolated from Main Campus servicing colleges, and added configurable program durations (**2 to 6 years**) across Curriculum & Courses.
- **Form & Logbook Request Letter Upload & Doc-No Auto-Suggest**: Added a governance-gated **Request Letter** upload and viewer on Form & Logbook requests, automatic next document-number suggestions (including lettered series continuation like `02E → 03`), and atomic saving of assigned doc no./effectivity/revision on Proceed to Registration.
- **Global Always-Included DCN Approver, Signatory Mirroring & Office Head Fallback**: Added a global **Always-Included DCN Approver** setting in DCS Settings, automatic DRF-to-DCN signatory mirroring, active **Office Head** fallback for DRF/DCN Reviewer when unconfigured, current-user **Prepared by** prefill with office-account suggestions, and dismissible autocomplete suggestions.
- **Historical Backfill Mode, Date-Edit Toggle, Backup Delete Modal & Login Notice**: Added `is_historical_backfill` separation with a live-distribution bypass while client notifications are muted, a governance toggle to enable/disable **Request Date Edit**, a live recurring-document hint banner on **New DRF** when a title matches an existing controlled copy, a delete confirmation modal in **Admin → Backup & Restore** (with full DCS table coverage), and a one-time green **Account Ready** notice on the login page after an Admin registers a previously unregistered user.

### Changed
- **Redesigned Database & Generate Report Filter Drawers**: Upgraded the filter drawers in **DCS Database** and **Generate Report** with sectioned controls, removable active filter chips, segmented Revision Status toggles, searchable Originator/Office comboboxes, default `All` revision status across reports, and filtered-office clustering priority.
- **Instant Office Intake Tables & Deferred DCS Admin Loading**: Migrated Office Intake list pages (**My DRF**, **My DCN**, **Form & Logbook Requests**, **Incoming Documents**, **Masterlist**, **Courses**, and **Syllabi Monitoring**) to deferred client-side Alpine.js tables with shared ghost skeleton rows, 0ms search/status/pagination, and lightweight 15s fingerprint sync; added `wire:init` deferred loading with ghost skeletons across DCS Admin pages, Database, and Generate Report; and defaulted **OPCR** and **Monitoring** reports to all revision statuses.
- **Syllabi/TOS Monitoring Grouping, Access Gating & Batch UX**: Scoped Syllabi/TOS monitoring course types per college, grouped serviced-college courses by **Course Type · Year Level · Program** subgroups in **View Courses**, gated Syllabi/TOS DRF creation by academic college & clearance, stacked additional faculty cleanly under the 1st originator (still separated when printing), and added inline field-level validation error highlighting & auto-scroll on DRF Create.
- **Dark Mode, Mobile Responsiveness & Admin Console Polish**: Fixed low-contrast dark-navy icons and active revision dots in the **Document Detail** modal, replaced bright white dividers in Generate Report and DCS Settings **Copy Courses** preview, improved mobile/tablet (`≤ 900px`) DCS sidebar, header, floating calendar, and reports responsiveness, made Admin Console toggle-switch rows full-row clickable, and redesigned Register/Edit source-unit, originator, and Related Documents pickers.

### Fixed
- **Submitting-Office Notification Binding on User Transfer**: Kept office-intake notifications bound to the form's original submitting office even if the creator transfers to a different office later, and held paired DCN+DRF requests from Admin Requests until the paired DRF is submitted.
- **Syllabi Prefill, Duplicate Faculty & Recurring Auto-Select**: Separated servicing college vs. program college on Syllabi DRF Register prefill, prevented duplicate faculty originators on the same course in batch DRFs, resolved per-course faculty names from `dcs_syllabi_drf`, and fixed `purpose=recur` auto-selection when switching from New DRF to Recurring DRF.
- **Draft Saves, Dropdown Positioning & Duplicate Toasts**: Skipped synchronous Google Drive scan renames during draft saves, synced lifecycle folder placement on publish/obsolete, fixed Register/Edit fixed dropdown positioning under CSS `zoom`, fixed Masterlist download templates, and suppressed duplicate DCS 500 toasts when `rms-error.js` is active.

---

## [DCS v1.2.1] - 2026-12-14
### Added
- **Collapsible Parent–Child Revision History in Office Masterlist**: Upgraded the Office Intake **Masterlist** to match the Admin Database's parent–child family model—keeping complete distributed revision chains intact (latest revision as the parent row, superseded/obsolete revisions as collapsible child rows underneath), with **Item No.** and **Status** (`Latest`, `Superseded`, `Obsolete`) columns, `+N` revision pills, and an **Expand / Collapse all revisions** button.
- **Previous-Year Curriculum Registration for Admin DCS**: Enabled Admin DCS to add and manage previous/phased-out curriculum versions and courses across all colleges in **Curriculum & Courses**, paired with a **Curriculum Version** selector and **Include previous / phased-out** toggle on Register and Edit Document.
- **Tab-Close Session Termination**: Closing a browser tab now terminates the session so reopening with `Ctrl + Shift + T` redirects to the login screen instead of restoring the last authenticated page, while keeping normal reloads, navigation, and background Livewire polls unaffected.

### Changed
- **Instant Distribution & Retrieval Monitor**: Made **View Details** modals, **Document Type** pills, **Subtype** pills, **Status** filters, **Search**, and **Mark Distributed / Mark Retrieved** (single and batch) respond instantaneously with zero roundtrip delay; moved already-distributed offices automatically to the bottom so undistributed offices stay at the top; and memoized working-hours config to eliminate 498 redundant cache queries per load.
- **Redesigned Syllabi & TOS/Rubrics Monitoring**: Required selecting **Academic Year** (sorted oldest to newest) and **Semester** first with **Curriculum Version** and **Course Type** defaulting to All; upgraded KPI cards, program compliance progress bars, and the tabbed **Courses Breakdown** drawer (`All | Syllabi | TOS / Rubrics`) with full course titles, code chips, and curriculum badges for both Controlled and Lacking courses.
- **DRF/DCN Layout, Syllabi Headers & Review Guardrails**: Clamped long originator lists to 2 lines with ellipsis on DRF/DCN tables, unified the College/Program **All / Clear** toggle button, formatted Syllabi year-level headers as `1st Year, 1st Sem` / `2nd Year, 1st Sem`, and required Step 1 office notification before checking Step 2 physical receipt in Requests Review.

### Fixed
- **Same-Course Faculty Exclusion in Syllabi Batch Mode**: Hidden faculties already entered in Faculty #1 (or another slot / prior submission for the same course) from **Suggested Originators** in Faculty #2+ slots.
- **Multi-Program Syllabi Merging, Source Unit & Validation**: Fixed multi-program (e.g., BSM + BSN) Syllabi/TOS requests merging into existing registrations/drafts (including single-program follow-ups), preserved faculty credentials containing commas (`, MNE`, `, MAN`), auto-prefilled the requestor's **Source Unit** on Masterlist, and resolved curriculum-versioned course and `4th Year` year-level validation errors.
- **Draft-Linked DRF Banner & Additional Faculty Scope**: Prevented draft-linked DRFs from showing a premature `Registered` banner before saving/appraising, and included draft-linked DRFs when viewing **Allow additional faculty submission**.

---

## [DCS v1.2.0] - 2026-12-09
### Added
- **Admin-Approved Post-Registration Date-Only Edit**: Offices can now click **Request Date Edit** on already print-approved or registered DRFs and DCNs with an audit reason; requests appear directly in **Document Registration → Requests** with a `Date edit approval` status, an inline right-sidebar approval card alongside the Print Preview, live auto-unlock on the office page without refreshing, automatic syncing of the corrected DRF/DCN date to the linked registered record, and full ISO 9001:2015 audit logging.
- **One-Click "Duplicate for Next S/Y" for Syllabi & TOS**: Added a **Duplicate for Next S/Y** action on Syllabi/TOS DRFs that opens a Recurring DRF with the previous controlled document auto-selected, School Year advanced to the next S/Y, and courses, per-course originators/faculties, shared description, distribution offices, and signatories prefilled.
- **Monitoring & Distribution Pending Badge + 3-Working-Day Overdue Tracking**: Added live pending-distribution office count badges on the **Monitoring** sidebar item and **Distribution & Retrieval** tab, preloaded **Distribution & Retrieval** dashboard modals for instant (0ms) opening and closing, and upgraded the 3-working-day distribution SLA calculator to exclude weekends, Philippine holidays, and DCS Calendar work suspensions—flagging both pending and late-distributed offices as **Overdue**.
- **Office-Scoped Originator & College Faculty Autocomplete**: Added instant, privacy-scoped originator autocomplete across Office Intake DRF and DCN forms (including dynamic Syllabi Batch Mode cards), pulling from the office's own originators and matching college faculty catalog (`dcs_faculties`) while preventing duplicate faculty selection per course and handling credentials containing commas (e.g., `, MPH`, `, MAN`).
- **Google Docs / Drive Review Access Reminder**: Added an inline access reminder with a one-click **Copy** button for `documentcontroller@cspc.edu.ph` inside the **Document link for review** card on DRF and DCN forms.
- **Item Numbers in Requests Queue**: Added a continuous `No.` column to **Document Registration → Requests** for easier tracking across pages.
- **DCS Recycle Bin Bulk Selection & Redesigned Action Bar**: Added per-item checkboxes, **Select All on this page**, and bulk **Restore Selected** / **Delete Selected Forever** to the Admin Recycle Bin **DCS Documents** and **DCS Settings** tabs, along with a redesigned bulk selection bar across all Recycle Bin tabs.

### Changed
- **Unified Syllabi & TOS Two-Pane College / Program Picker**: Matched the two-pane **College / Program** picker design, **All / Clear** actions, `selected/total` pill badges, and inline amber single-college lock warning with one-click **Clear selected** across both Office Intake and Admin Registration/Edit, with instant non-blocking UI updates.
- **Single Shared Description in Syllabi Batch Mode**: Replaced per-course descriptions in Syllabi/TOS Batch Mode with one shared **Description / Reason for Request** field that automatically applies to every printed DRF in the batch.
- **Office-Scoped DCN Revision Visibility**: Scoped **Find the Document to Revise** (DCN) so offices only see and revise controlled documents owned by their office or distributed to and received by their office, while excluding Syllabi/TOS from DCN.
- **Cleaner Office DRF / DCN Layout & Unified Typography**: Aligned `+ New DRF`, `Recurring DRF`, and `+ New DCN` buttons with the status filter pill bar, unified DCS UI fonts to `Inter`, redesigned Admin Search Documents cards to match Office Intake, added sticky suggestion headers, and improved Incoming Documents bulk selection and Receive controls.
- **Admin DCS Activity Logs & ISO 9001:2015 Readiness**: Upgraded Activity Logs with human-readable titles, field-level `Old → New` diffs, `Type › Sub-Type` pills, and accurate `DCS` vs `Office Intake` page attribution; enforced Admin DCS PDF size, OCR, and PDF Compare settings; and scheduled automated governance & expired-draft cleanup.
- **Redesigned Admin System Settings (DCS Tab) & Icy-Blue Freeze Mode Banner**: Converted all 5 Document Control (DCS) settings cards in **Admin Console → System Settings** to the full-width landscape layout matching General, DTS, and RDP, and styled the **Office Intake Submissions Paused** banner and modal in a distinct icy sky-blue theme so it stands apart from the outside-working-hours notice.

### Fixed
- **Multiple Faculties Carrying Over to Admin Registration**: Fixed credential-aware splitting (`RegisterPersistHelper::parseSyllabiFacultyNames`) and removed the 2-faculty cap so 3+ unique faculties on a Syllabi DRF transfer intact into Admin Registration and Edit.
- **Revising Documents Without a Registered Originator**: Fixed `The finder originator field is required.` error on DCN so controlled documents with a blank originator can still be revised.
- **Completed Recurring Syllabi Visibility**: Hidden completed Syllabi/TOS editions from **Find the Document to Recur** regardless of `latest`/`superseded` status once all courses for the next school year are already requested or registered.
- **Fresh Register Document Reload**: Cleared stale Syllabi dropdown state from `sessionStorage` when refreshing **Register Document** so new registrations always start blank unless resuming a draft.
- **Portal Client Error (`Illegal invocation`)**: Renamed colliding Alpine `open` dropdown state to `dropdownOpen` in notification components and bound `window.fetch` receiver in `rms-error.js`.

---

## [Admin v1.5.2] - 2026-12-07
### Added
- **Developer-Only Permanent Delete in Recycle Bin**: Added single and bulk **Permanent Delete** actions across all Admin Recycle Bin tabs (Offices, Clusters, Roles, Flows, Users, Record Series, Series Types, DCS Documents, and DCS Settings), visible and usable only when **Developer Clearance** (`is_developer`) is enabled, with a confirmation modal and automatic foreign-key cascade cleanup.

### Changed
- **Simplified "What's New" Patch Notes Widget**: Filtered the floating **What's New** widget to show only unseen releases since the user's last view, grouped into a single scrollable page per subsystem so multiple missed versions can be read continuously.

### Fixed
- **Google SSO HTTPS Redirect Behind Proxies & Cloudflare Tunnel**: Updated URL scheme detection in `AppServiceProvider` to honor `X-Forwarded-Proto: https` and Cloudflare `CF-Visitor` headers during boot, resolving `Error 400: redirect_uri_mismatch` when using `GOOGLE_REDIRECT_URI=dynamic` on HTTPS deployments.

---

## [DTS v2.4.3] - 2026-12-06
### Added
- **QR Print Paper Size Selector**: Added paper size options (`Short / Letter`, `A4`, `Long / Folio`, and `Legal`) in the **Arrange QR Code for Printing** editor with matching Portrait/Landscape orientation and `@page` print output.

### Fixed
- **Logbook Received & Forwarded Visibility**: Fixed DTS Logbook queries so transactions created in earlier months appear in the month they were received or forwarded, and corrected the `dts_sequence_list` join to match `dts_transaction_flow.id`.
- **Edit Info 500 Error**: Resolved server error when opening **Edit Info** on Transaction Dossier modals by guarding `dts_classifications` lookups with a built-in fallback list (`Simple`, `Complex`, `Highly Technical`).
- **Unclosable Upload Modal & Locked Property Spam**: Fixed client-side `$wire.set('selectedTransactionId', ...)` calls on the `#[Locked]` property that caused `CannotUpdateLockedPropertyException` polling errors and blocked closing the **Upload Circulated Document** modal; closing is now instant on the client side.
- **QR Code Text Clipping & Viewport Zoom Scaling**: Fixed auto-fit text sizing for Big, Medium, and Small QR codes, corrected QR drag deltas under CSS viewport `zoom`, and switched modal backdrops to `inset: 0` so they cover the full screen.
- **Duplicate Upload Button**: Hid the duplicate footer **Upload Document** button while editing transaction metadata.

### Changed
- **Notification Toast Position**: Relocated the popout notification and alert stack to the bottom-left corner so it no longer crowds the bottom-right floating action buttons.

---

## [RDP v1.1.1] - 2026-12-06
### Fixed
- **NAP Form 1–3 & Pending Print Preview Fitting**: Updated Print Preview modals across NAP Form 1, 2, 3, and Pending List to fill the viewport cleanly under CSS `zoom`, prevented action button wrapping, and reset `#article-container` in `@media print` for edge-to-edge printing.

---

## [Admin v1.5.1] - 2026-12-06
### Added
- **Expandable Patch Notes Widget**: Added an **Expand / Restore** button to the floating **What's New** widget with zoom-safe full-viewport expansion.

### Fixed
- **Error Tickets Occurrence Timeline Selection**: Added per-event selection so individual hits in the Occurrence Timeline highlight independently and display their specific reference code, timestamp, reporter, and URL in the Inspector panel.
- **Chatify Expand Sizing**: Switched maximized Chatify widget dimensions to zoom-safe inset positioning so it expands across the full viewport.
- **Patch Notes Missing Icons**: Replaced Font Awesome icons with inline SVGs in the Patch Notes widget so all icons render reliably on the Portal and across all subsystems.

---

## [DTS v2.4.2] - 2026-11-21
### Added
- **Interactive Patch Notes Console**: Integrated floating release notes widget accessible across the university portal and subsystem sidebars.
- **Urgent Notification Animations**: Smooth spring pop-in entrance animation and real-time alert banners for high-priority incoming transactions.

### Fixed
- **Scanner Terminal Camera Abort**: Suppressed unhandled video surface abort error when switching camera modes or closing the scanner on Windows.
- **Livewire $cleanup Reference Error**: Resolved client exception in scanner modal by replacing legacy cleanup hooks with native Alpine `destroy()` lifecycle handlers.
- **Header Icon Alignment**: Standardized guide, bell, and action dropdown vertical alignment and dynamic gap spacing.

### Changed
- **Multi-Office Route Timeline**: Streamlined transaction timeline layout for long multi-step office flows.

---

## [Admin v1.5.0] - 2026-11-20
### Added
- **Dedicated Subsystem Patch Notes Manager**: Admin Console module under Subsystems for authoring, publishing, and previewing release notes.
- **Real-Time Delivery Auditing**: Instant timeline status updates upon physical receipt and forwarding of documents.
- **Prewarming Enhancements**: Background link prefetching for high-frequency admin and DTS navigation targets.

### Fixed
- **Transaction Details Popout Gap**: Corrected flexbox overflow and vertical spacing in transaction history views.
- **Database Sequence Sync**: Ensured automated foreign key validation on custom flow steps.

---

## [RDP v1.1.0] - 2026-11-15
### Added
- **Interactive Page Manual System**: Context-aware floating guide manuals mapped per route and modal across DTS, RDP, and Admin.
- **Subsystem Version Logs**: Audit logging for module activation, deactivation, and semantic version increments.
- **Smart Search Architecture**: Multi-field tokenize relevance scoring across transaction catalogs and user registers.

### Fixed
- **Session Guard Refresh**: Fixed stale CSRF token polling during prolonged inactivity periods.
