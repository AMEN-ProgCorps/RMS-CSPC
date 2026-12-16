# Curriculum & Courses (Admin DCS)
Manage colleges, academic programs, school years, curriculum versions, and course catalogs across all colleges in the institution.

## Managing Programs & School Years
- **College Selector**: Switch between any college to inspect or manage its programs, curricula, and courses.
- **Add / Edit Program**: Click **+ Add Program** (or the pencil icon on an existing program) to create or update a program's code and full name.
- **Add School Year**: Click **+ Add School Year** to register previous years (for historical backfill) or upcoming academic years.

## Cohort-Based Curriculum Rollout
Each curriculum version is tied to a **School Year** (which automatically sets its effective start year and updates `S/Y YYYY-YYYY` in the curriculum name):
- **Automatic Year-Level Progression**: When a program has an Old (Baseline or earlier S/Y) curriculum and a New curriculum (e.g., `S/Y 2026-2027`):
  - In `S/Y 2026-2027`, **1st Year** uses the New Curriculum while **2nd–4th Year** continue using the Old Curriculum.
  - Each subsequent academic year, the New Curriculum advances one year level (`1st–2nd Year`, `1st–3rd Year`, then `1st–4th Year`) until the Old Curriculum's last cohort graduates.
- **Copy Courses Inline**: When creating a new curriculum, copy courses from any program/curriculum in the college and click the **pencil icon** on any checked course to edit its code, title, or type before saving.
- **Default vs. Phased Out**:
  - **Default**: Pre-selected curriculum for new incoming cohorts.
  - **Phased Out**: Manually retires a curriculum from active Syllabi/TOS DRFs and Monitoring while preserving all historical records (still accessible when *"Include phased-out curricula"* is checked).
- **Recycle Bin**: Deleted curricula, programs, and courses move to the **DCS Recycle Bin** (separated cleanly under DCS tabs) and can be restored anytime.
