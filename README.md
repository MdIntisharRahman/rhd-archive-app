# `rhd_bridge_archive_entry_app` — RHD Bridge Design Archive Nextcloud App

Production-ready custom Nextcloud application (Nextcloud 29–35+, PHP 8.1+, PostgreSQL 16, Vue 3 + `@nextcloud/vue` v9 + `@nextcloud/files` v4) for the Roads and Highways Department (RHD) Bridge Design Archive.

## Key Features

- **Modern Files `+ New` Menu Integration (`@nextcloud/files` v4):** Injects **New Bridge Archive Entry** into the Files `+ New` menu with zero deprecated `OCA.Files` APIs.
- **Standardized Folder Provisioning (Two Work Modes):**
  - **Zonal Demand:** `{Archive Root}/{Road Zone}/{Road Circle}/{Road Division}/{Road Class}-{Road Number}/{km}+{mmm}/{Type}/[Phase N/]`
  - **Project Work:** `{Archive Root}/{Project Name}/{Package No.}/{Road Zone}/{Road Circle}/{Road Division}/{Road Class}-{Road Number}/{km}+{mmm}/{Type}/[Phase N/]`
  - Always ensures `Official Correspondence/`, `Attachment Documents/`, and self-documenting `metadata.json` exist.
- **Interactive Conflict Resolution:** Checks `{Chainage}/{Type}` before committing and offers **Create New Phase (Phase 1–3)** or **Append to Existing Folder**.
- **PostgreSQL-Backed RHD Master Catalog (Admin-Editable):**
  - Automatically seeds all RHD Zones, Circles, Divisions (`data/zones-rhd.json`), Road Numbers (`data/roads-rhd.json`), and default dropdowns into PostgreSQL on first load.
  - Regular users pick from cascading dropdowns (or enter a custom value with an inline reminder).
  - **Administrators only** can add/deactivate Zones, Circles, Divisions, Road Numbers, and Dropdown options directly from the **Manage Catalog (Admin)** modal in **RHD Archive Search**.
- **Dedicated Archive Search App & Strict Division RBAC:**
  - Top navigation entry (**RHD Archive Search**) sharing the exact same criteria fields.
  - Dynamically scopes SQL results to the logged-in user's Nextcloud mounts (`/Bridge Design Division-1|2|3` or `/Approved Design Archive`) and resolves live `fileId` links for both **Open Folder** and **Open in New Tab**.
  - Streaming UTF-8 **CSV Export** with spreadsheet formula-injection neutralization.
- **OCS v2 API for `acqform.rhdbridge.com`:** See [INTEGRATION_ACQFORM.md](./INTEGRATION_ACQFORM.md).
- **Opt-In Raw Creation Guard (`ArchiveGuardListener`):** Disabled by default (`enforce_guard = 0`).

## Local Build

```bash
cd rhd_bridge_archive_entry_app
npm install
npm run build
```

Compiled ES module bundles are written to `js/rhd_bridge_archive_entry_app-main.mjs` and `js/rhd_bridge_archive_entry_app-search.mjs`.

## Docker Deployment (Nextcloud + PostgreSQL 16)

1. Copy the compiled `rhd_bridge_archive_entry_app/` directory into your Nextcloud container's custom apps volume:

```bash
cp -r rhd_bridge_archive_entry_app /path/to/nextcloud/custom_apps/rhd_bridge_archive_entry_app
chown -R 33:33 /path/to/nextcloud/custom_apps/rhd_bridge_archive_entry_app
```

2. Enable the app and run the PostgreSQL migration inside the Nextcloud container:

```bash
docker exec -u www-data nextcloud php occ app:enable rhd_bridge_archive_entry_app
docker exec -u www-data nextcloud php occ migrations:status rhd_bridge_archive_entry_app
```

3. Verify external storage mounts match the expected names:
   - Division groups: `/Bridge Design Division-1`, `/Bridge Design Division-2`, `/Bridge Design Division-3` (mounted to `/mnt/01_archive/BDD-1`, `BDD-2`, `BDD-3`).
   - Executive group: `/Approved Design Archive` (containing `Archive BDD-1`, `Archive BDD-2`, `Archive BDD-3`, and optionally `acqform_data`).

4. **(Optional) Enable Raw Creation Guard:**

```bash
# Enable strict guard (blocks raw manual folder creation above leaf folders)
docker exec -u www-data nextcloud php occ config:app:set rhd_bridge_archive_entry_app enforce_guard --value=1

# Disable guard
docker exec -u www-data nextcloud php occ config:app:set rhd_bridge_archive_entry_app enforce_guard --value=0
```
