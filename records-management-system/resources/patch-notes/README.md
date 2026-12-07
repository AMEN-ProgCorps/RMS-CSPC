# System Release Notes & Patch Updates

All notable updates, fixes, improvements, and changes across the Records Management System (RMS) are documented here.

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
