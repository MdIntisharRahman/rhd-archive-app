# External Integration Guide: `acqform.rhdbridge.com` OCS v2 API

The `rhd_bridge_archive_entry_app` app exposes authenticated Nextcloud **OCS v2** endpoints so the `acqform.rhdbridge.com` backend can check, provision, upload files to, and search the RHD Bridge Design Archive using HTTP Basic Auth (no browser CSRF token required).

## Authentication Setup

1. In Nextcloud, create or use the service user `acqform_svc` and assign it access to its target mount (e.g., `/Approved Design Archive` or `/acqform_data` or `/Bridge Design Division-1|2|3`).
2. Generate a **Nextcloud App Password** under **Personal Settings → Security → Devices & sessions**.
3. Send every request with:
   - `Authorization: Basic base64("acqform_svc:APP_PASSWORD")`
   - `OCS-APIRequest: true`
   - `Accept: application/json`

## Endpoints

Base URL:
```text
https://cloud.rhdbridge.com/ocs/v2.php/apps/rhd_bridge_archive_entry_app/api/v1
```

| Method | Endpoint | Purpose |
| :--- | :--- | :--- |
| `POST` | `/check` | Inspects whether `{Chainage}/{Type}` already exists and lists existing/available Phases (`1..3`). |
| `POST` | `/commit` | Provisions Zonal/Project folder tree, `Official Correspondence/`, `Attachment Documents/`, `metadata.json`, streams attached files, and indexes in PostgreSQL. |
| `GET` | `/search` | Queries indexed archive records scoped to the authenticated account's accessible mounts. |

---

## 1. `curl` Verification Examples

### Check Existence
```bash
curl -sS -u "acqform_svc:YOUR_APP_PASSWORD" \
  -H "OCS-APIRequest: true" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -X POST "https://cloud.rhdbridge.com/ocs/v2.php/apps/rhd_bridge_archive_entry_app/api/v1/check?format=json" \
  -d '{
    "archive_root": "BDD-1",
    "work_mode": "zonal",
    "road_zone": "Dhaka Zone",
    "road_circle": "Dhaka",
    "road_division": "Dhaka",
    "road_class": "N",
    "road_number": "N-5",
    "chainage_km": 12,
    "chainage_m": 50,
    "structure_type": "Bridge"
  }'
```

### Commit Entry + Upload Files (Multipart)
```bash
curl -sS -u "acqform_svc:YOUR_APP_PASSWORD" \
  -H "OCS-APIRequest: true" \
  -H "Accept: application/json" \
  -X POST "https://cloud.rhdbridge.com/ocs/v2.php/apps/rhd_bridge_archive_entry_app/api/v1/commit?format=json" \
  -F "archive_root=BDD-1" \
  -F "resolution=create" \
  -F "work_mode=project" \
  -F "project_name=Western Bridge Improvement Project" \
  -F "package_no=PW-04" \
  -F "road_zone=Dhaka Zone" \
  -F "road_circle=Dhaka" \
  -F "road_division=Dhaka" \
  -F "road_class=N" \
  -F "road_number=N-5" \
  -F "chainage_km=12" \
  -F "chainage_m=50" \
  -F "structure_type=Bridge" \
  -F "gps_easting=90.4125" \
  -F "gps_northing=23.8103" \
  -F "entry_year=2026" \
  -F "drawing_no=BDD-1/N5/2026/04" \
  -F "note_no=N-2026-118" \
  -F "struct_name=Turag River Bridge" \
  -F "upload_target=Attachment Documents" \
  -F "files[]=@/path/to/bridge_layout.pdf" \
  -F "files[]=@/path/to/structural_model.dwg"
```

### Search Indexed Entries
```bash
curl -sS -u "acqform_svc:YOUR_APP_PASSWORD" \
  -H "OCS-APIRequest: true" \
  -H "Accept: application/json" \
  "https://cloud.rhdbridge.com/ocs/v2.php/apps/rhd_bridge_archive_entry_app/api/v1/search?format=json&road_class=N&road_number=5&structure_type=Bridge"
```

---

## 2. Python Client Example (`requests`)

```python
import requests

NC_BASE = "https://cloud.rhdbridge.com/ocs/v2.php/apps/rhd_bridge_archive_entry_app/api/v1"
AUTH = ("acqform_svc", "YOUR_APP_PASSWORD")
HEADERS = {
    "OCS-APIRequest": "true",
    "Accept": "application/json",
}

def commit_bridge_archive(metadata: dict, file_paths: list[str]) -> dict:
    # 1. Check if folder already exists
    check_resp = requests.post(
        f"{NC_BASE}/check?format=json",
        auth=AUTH,
        headers=HEADERS,
        json=metadata,
        timeout=30,
    )
    check_resp.raise_for_status()
    check_data = check_resp.json()["ocs"]["data"]

    payload = dict(metadata)
    if not check_data["exists"]:
        payload["resolution"] = "create"
    elif check_data.get("next_available_phase"):
        payload["resolution"] = "new_phase"
        payload["phase_number"] = str(check_data["next_available_phase"])
    else:
        payload["resolution"] = "append"

    # 2. Commit & upload files
    opened = []
    try:
        files = []
        for path in file_paths:
            fh = open(path, "rb")
            opened.append(fh)
            files.append(("files[]", (path.split("/")[-1], fh)))

        commit_resp = requests.post(
            f"{NC_BASE}/commit?format=json",
            auth=AUTH,
            headers=HEADERS,
            data=payload,
            files=files,
            timeout=180,
        )
        commit_resp.raise_for_status()
        return commit_resp.json()["ocs"]["data"]
    finally:
        for fh in opened:
            fh.close()
```

---

## 3. Node.js Client Example (`fetch` + `FormData`, Node 18+)

```javascript
import fs from 'node:fs'
import path from 'node:path'

const NC_BASE = 'https://cloud.rhdbridge.com/ocs/v2.php/apps/rhd_bridge_archive_entry_app/api/v1'
const AUTH_HEADER = 'Basic ' + Buffer.from('acqform_svc:YOUR_APP_PASSWORD').toString('base64')

export async function commitBridgeArchive(metadata, filePaths = []) {
  const form = new FormData()
  for (const [key, value] of Object.entries(metadata)) {
    if (value !== null && value !== undefined && value !== '') {
      form.append(key, String(value))
    }
  }
  form.set('resolution', metadata.resolution || 'create')
  form.set('upload_target', metadata.upload_target || 'Attachment Documents')

  for (const filePath of filePaths) {
    const buffer = fs.readFileSync(filePath)
    form.append('files[]', new Blob([buffer]), path.basename(filePath))
  }

  const res = await fetch(`${NC_BASE}/commit?format=json`, {
    method: 'POST',
    headers: {
      Authorization: AUTH_HEADER,
      'OCS-APIRequest': 'true',
      Accept: 'application/json',
    },
    body: form,
  })

  if (!res.ok) {
    throw new Error(`Nextcloud OCS commit failed (${res.status}): ${await res.text()}`)
  }
  const json = await res.json()
  return json.ocs.data
}
```
