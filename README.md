# AETHER OS v2.0

**A single-file, zero-dependency, native PHP cyber-deck & real-time server command center.**

AETHER OS turns a single `index.php` file into an interactive multi-view web application featuring live server telemetry, a backend PHP shell, a native OpenSSL/bcrypt Crypto Lab, an extensions explorer, and a reactive neural canvas UI—with **no database, no Composer, and no external CDN assets**.

---

## ✨ Features

* **Single-File Architecture:** Entire backend API router, session state, UI, CSS, canvas animation, and Web Audio SFX packed into one `index.php`.
* **Live Server Telemetry:** Polls real-time PHP runtime info, OS details, RAM footprint (`memory_get_usage` / peak), disk usage, session request count, and live API latency with a canvas sparkline.
* **Interactive Backend PHP Shell:** Execute server-side commands (`sysinfo`, `bench`, `hash`, `uuid`, `ext`, `ip`, `date`, `help`, `clear`) with command history (`↑` / `↓`) and quick-action chips.
* **Live CPU/Hash Benchmark:** Run 150,000 SHA-256 rounds directly on the PHP engine to measure actual throughput (`hashes/sec`) on your host machine.
* **Crypto Lab (Native OpenSSL & Hashing):**
  * `AES-256-CBC` Encrypt & Decrypt (with random 16-byte IV)
  * `PASSWORD_BCRYPT` hashing
  * `HMAC-SHA256` signing
* **PHP Extensions Explorer:** Searchable grid of all loaded PHP extensions along with their installed versions.
* **Session Scratchpad:** Persistent server-side notes stored in `$_SESSION` with add/delete support.
* **Command Palette (`Ctrl+K` / `Cmd+K`):** Linear/Raycast-style quick switcher to jump between views or trigger terminal commands.
* **4 Dynamic Themes & Reactive Canvas:** Switch between **Cyan**, **Violet**, **Emerald**, and **Amber**—synchronizing the UI, sparkline, and interactive neural constellation background.
* **Synthetic Web Audio SFX:** Subtle built-in feedback sounds generated via the Web Audio API (toggleable via `SFX: ON/OFF`).

---

## 🚀 Quick Start

### Requirements

* **PHP 8.0+** (recommended; uses `declare(strict_types=1)`, arrow functions, and `random_bytes`)
* `openssl` extension enabled (required for AES-256-CBC in Crypto Lab)

### Run Locally (PHP Built-in Server)

1. Clone or download this repository:

   ```bash
   git clone https://github.com/your-username/aether-os.git
   cd aether-os
   ```
2. Start the PHP built-in server:

   ```bash
   php -S localhost:8000
   ```
3. Open your browser at <http://localhost:8000>.

Alternatively, drop `index.php` into your `htdocs` (XAMPP), `www` (Laragon/WAMP), or Nginx/Apache document root.

---

## 🧭 Internal API Endpoints

All endpoints are routed internally through `?api=<endpoint>` inside `index.php` and return JSON:

| Endpoint | Method | Description |
| :--- | :--- | :--- |
| `?api=telemetry` | `GET` | Returns PHP version, OS, memory, disk usage, load average, and session request count. |
| `?api=terminal` | `POST` | Executes a whitelisted shell command (`{"cmd": "bench"}`). |
| `?api=crypto` | `POST` | Runs `encrypt`, `decrypt`, `bcrypt`, or `hmac` (`{"mode": "...", "key": "...", "text": "..."}`). |
| `?api=extensions` | `GET` | Lists all loaded PHP extensions and their versions. |
| `?api=notes` | `GET` / `POST` / `DELETE` | Reads, adds, or removes notes stored in `$_SESSION['notes']`. |

---

## 🖥️ Terminal Commands

| Command | Description |
| :--- | :--- |
| `help` | List all available commands |
| `sysinfo` | Display PHP runtime, OS, memory limit, extensions count, and server software |
| `bench` | Run a live 150,000-round SHA-256 benchmark |
| `hash <text>` | Generate SHA-256, SHA-1, and MD5 digests |
| `uuid` | Generate a cryptographically secure UUIDv4 |
| `ext [filter]` | List loaded PHP extensions (optionally filtered) |
| `ip` | Inspect client IP and User-Agent |
| `date` | Show ISO-8601 server timestamp and timezone |
| `clear` | Clear terminal output |

---

## ⚠️ Security Notice

AETHER OS is designed as a **local developer tool, showcase, and sandbox**. If you deploy it to a public server, consider putting it behind authentication (e.g., HTTP Basic Auth or a reverse proxy) so telemetry, server environment details, and the benchmark endpoint are not publicly exposed.

---

## 📄 License

This project is open-source and available under the [MIT License](LICENSE).
