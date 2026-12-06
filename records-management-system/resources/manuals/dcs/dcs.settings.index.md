# Settings
Maintain DCS reference catalogs used by registration, syllabi, and office forms.

## Tabs on this page
- **Document Types**
- **Signatories** (including effective-date timelines, cluster/office scopes, and DRF/DCN template links where offered)
- **Originators** (auto-synced from Registration and Office Intake; comma-separated people split into individual records without case-insensitive duplicates while preserving name extensions like `Jr.`, `III`, `PhD`, `LPT`)
- **Faculty** (auto-synced from Syllabi registration and linked to colleges; comma-separated names split cleanly while keeping extensions/credentials like `RM`, `RN`, `MAN`, `MNE`, `MSPH`, `PhD` attached)
- **Colleges**
- **Programs**
- **Semesters**
- **School Years**
- **Course Names** (includes bulk CSV where offered)

## Actions
- Add / edit / bulk CSV import / soft-delete catalog rows (deleted settings items go to Admin Console → Recycle Bin).
- Multi-person comma-separated entries added or imported into **Originators** or **Faculty** are automatically split into separate records (keeping name extensions intact) and deduplicated case-insensitively.

> [!NOTE]
> Calendar event creation is on the **Dashboard** calendar (needs Settings module to mutate)—not a tab on this Settings page. User/role admin is outside DCS Settings.
