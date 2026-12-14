# RMS-CSPC
Records Management System Version 2 Development

This is the development repository for the **Records Management System (RMS) Version 2** for CSPC. The application is built using Laravel 13, Livewire, and is fully containerized with Docker.

---

## 🚀 Quick Start with Docker

The entire stack (PHP/Laravel application, PostgreSQL database, Node/Vite development server, Adminer, and Chatify WebSocket server) is containerized. You do not need to install PHP, Composer, Node.js, or PostgreSQL locally on your host machine.

### Prerequisites
- [Docker Desktop](https://www.docker.com/products/docker-desktop/) (includes Docker Compose)

### Setup & Running the Application

1. **Navigate to the application folder:**
   ```bash
   cd records-management-system
   ```

2. **Start the containers:**
   Run the following command to build the images and start the services:
   ```bash
   docker compose up --build
   ```
   *(Note: Add the `-d` flag if you want to run the containers in detached/background mode).*

3. **Database Migrations:**
   During startup, the container entrypoint script will automatically wait for the PostgreSQL database to become healthy and then run migrations (`php artisan migrate --force`).

4. **Verify Application Key:**
   The `.env.docker` file contains a pre-configured `APP_KEY`. If you need to generate a new key or re-key the application, run:
   ```bash
   docker compose exec app php artisan key:generate
   ```

---

## 🌐 Services and Ports

Once the containers are running, the following services are available:

| Service | Host URL | Description |
| :--- | :--- | :--- |
| **Laravel App** | [http://localhost](http://localhost) | The main Records Management System application (Port `80`). |
| **Adminer** | [http://localhost:8088](http://localhost:8088) | Database management interface (Port `8088`). |
| **Vite Dev Server** | [http://localhost:5173](http://localhost:5173) | Hot Module Replacement (HMR) for frontend assets (Port `5173`). |
| **PostgreSQL Database** | `localhost:5432` | PostgreSQL Database server (Port `5432`). |
| **Chatify WebSocket** | `ws://localhost:8164/ws` | Real-time chat & notifications (`rms_websocket` bound to `127.0.0.1:8080`, also proxied via `rms_app` on port `8164`). |

---

## 🔌 Chatify WebSocket Production Setup (HTTPS / Reverse Proxy)

When deploying behind an HTTPS domain (e.g., `https://records.cspc.edu.ph`), **keep the internal Docker URLs unchanged** in `docker-compose.yml` and `.env.docker`:
- `PHP_APP_BASE_URL="http://app"` (internal `rms_websocket` → `rms_app` communication)
- `WS_INTERNAL_PUSH_URL=http://websocket:8080/internal/push` (internal `rms_app` → `rms_websocket` push)
- The Chatify frontend (`public/chatify/assets/js/app-part1.js`) automatically connects to `wss://<current-host>/ws` when served over HTTPS.

### Upstream Reverse Proxy Configuration

Because Docker's `rms_app` listens on HTTP (`127.0.0.1:8164`) and `rms_websocket` binds to `127.0.0.1:8080`, the **host/outer reverse proxy** (or Cloudflare Tunnel) handling HTTPS must forward the `/ws` path with WebSocket `Upgrade` headers. Otherwise, `/ws` returns `404 Not Found` and clients fall back to repeated reconnect/polling loops.

#### Option 1: Host Nginx
Add inside the `server { ... }` block for your domain (pointing to `127.0.0.1:8080` directly, or `127.0.0.1:8164` via `rms_app`):
```nginx
location ^~ /ws {
    proxy_pass http://127.0.0.1:8080;
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_read_timeout 86400s;
    proxy_send_timeout 86400s;
}
```
Reload Nginx after editing:
```bash
sudo nginx -t && sudo systemctl reload nginx
```

#### Option 2: Host Apache
Enable `proxy_wstunnel` and add to `<VirtualHost *:443>`:
```apache
ProxyPass /ws ws://127.0.0.1:8080/ws
ProxyPassReverse /ws ws://127.0.0.1:8080/ws
```

#### Cloudflare (if enabled)
- Ensure **Network → WebSockets** is turned **ON** in the Cloudflare dashboard.
- If using Cloudflare Tunnel (`cloudflared`), route `/ws` to `http://127.0.0.1:8080` (or `http://127.0.0.1:8164`).

### Verify the WebSocket Handshake
Run from a terminal to confirm the proxy upgrades `/ws` properly (expected status: `HTTP/1.1 101 Switching Protocols`):
```bash
curl -i -N -H "Connection: Upgrade" -H "Upgrade: websocket" -H "Sec-WebSocket-Version: 13" -H "Sec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==" https://records.cspc.edu.ph/ws
```

---

## 🗄️ Database Connection Details

These details are defined in [records-management-system/.env.docker](file:////RMS-CSPC/records-management-system/.env.docker) and are used to connect to the database:

- **Host (from Host Machine):** `127.0.0.1` (Port: `5432`)
- **Host (from inside Docker Containers):** `db` (Port: `5432`)
- **Database Driver:** `pgsql`
- **Database Name:** `rms`
- **Username:** `adminrms`
- **Password:** `admin`

---

## 🛠️ Helpful Commands

Here are some common commands you can run while developing:

### Run Artisan Commands
To run any Artisan command inside the running application container:
```bash
docker compose exec app php artisan <command>
```
*Example (running seeders):*
```bash
docker compose exec app php artisan db:seed
```

### Stop the Application
To stop all running containers:
```bash
docker compose down
```

### Clean up Volumes
To stop containers and delete database and dependency volumes (warning: this resets database data):
```bash
docker compose down -v
```

---

## 📊 Project Status

We track the progress of different modules using the completion ratios below (the remaining ratio represents tasks in progress):

```mermaid
pie title Project Status Breakdown
    "Document Tracking System (Completed)" : 17
    "Document Tracking System (In Progress)" : 13
    "Records Disposition Program (Completed)" : 24
    "Records Disposition Program (In Progress)" : 6
    "Admin Console (Completed)" : 9
    "Admin Console (In Progress)" : 1
    "Profile Manager (Completed)" : 10
    "Portal Access Pages (Completed)" : 18
    "Portal Access Pages (In Progress)" : 2
    "External Tracking (Completed)" : 9
    "External Tracking (In Progress)" : 1
```

### Overall Completion Rate

```mermaid
pie title Overall Project Completion
    "Total Completed" : 87
    "Total In Progress" : 23
```

---

## ✨ Recent Key Features & Improvements

- **RDP NAP Forms (Forms 1, 2 & 3):** Official report generation with office-based section dividers, print preview modals, and hierarchical record series rendering.
- **Granular Role Clearances:** Added 18 individual per-form RDP clearances for NAP Forms 1, 2, and 3 (`access`, `modify`, `print`, `view_others`, `edit_others`, `print_others`), with admin-only toggles defaulting to `false` for security.
- **Strict Document File Validation:** Enforced strict document-only upload restrictions (`.pdf`, `.doc`, `.docx`, `.xls`, `.xlsx`, `.ppt`, `.pptx`, `.txt`, `.csv`, `.rtf`, `.odt`, `.ods`) on RDP file upload pages.
- **Docker & Vite HMR Optimization:** Enhanced HMR performance and asset resolution in Docker environments.
- **Dashboard UI Enhancements:** Monochromatic blue color palette with fixed stat card flex alignment.

---

## 📁 Repository Structure

- [records-management-system/](file:////RMS-CSPC/records-management-system): Main Laravel & Livewire web application source code and Docker setup.
- [database.sql](file:////RMS-CSPC/database.sql): Database backup/reference schema structure.
- [Progress.txt](file:////RMS-CSPC/Progress.txt): Development progress notes and status of different modules.
