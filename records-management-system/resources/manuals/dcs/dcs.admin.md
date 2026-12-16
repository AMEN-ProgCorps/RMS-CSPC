# Admin DCS Dashboard
Central workspace for Document Controllers and RFIU staff to register controlled documents, review office requests, monitor Syllabi & TOS compliance, and maintain masterlists.

## Core Modules
- **Document Registration (`/dcs/register`)**: Register **New**, **Revised**, or **Recurring** controlled documents with unified search, multi-document combined revisions (`+ Add Document`), instant previous revision history, and live drafts.
- **Office Requests (`/dcs/register/requests`)**: Single queue for **DRF**, **DCN**, **Form & Logbook Requests**, **Date Edit Approvals**, and **Non-Originating Office Revisions**, with a **Needs Approval** filter and real-time multi-tab lock protection.
- **Database / Masterlist (`/dcs/database`)**: Searchable institutional masterlist grouped by document family (latest revision as parent row, superseded/obsolete revisions collapsible underneath).
- **Distribution & Retrieval**: Track controlled copy distribution and retrieval per office (distributed offices automatically sort to the bottom so pending offices stay on top).
- **Curriculum & Courses (`/dcs/curricula`)**: Manage all colleges' programs, school years, cohort-based curriculum versions, and course catalogs.
- **Reports & Syllabi/TOS Monitoring**: Monitor controlled vs. lacking Syllabi and TOS/Rubrics with automatic cohort progression and configurable Servicing Colleges for GE, PE, and NSTP.
- **Audit & Edit History Explorer**: Searchable field-level audit trail showing genuine post-registration edits with compact per-course and per-revision diffs.
- **Recycle Bin**: Restorable archive for deleted documents, signatories, programs, curricula, and courses.

## Governance Controls (Admin Console → System Settings → DCS)
- **Mute Client / Office Notifications (Historical Backfill Mode)**: Silences distribution/registration notices while encoding historical records (2013–present). Obsolete revisions are always excluded from Incoming & client notifications.
- **Allow Office Intake Self-Print**: Lets offices print saved DRFs/DCNs immediately (excluding items awaiting Non-Originating or Date Edit approval).
- **Syllabi & TOS Servicing Colleges (GE, PE, NSTP)**: Assign whether each college handles its own GE/PE/NSTP or designate a servicing college (e.g., CAS for GE, CTDE for PE/NSTP).
