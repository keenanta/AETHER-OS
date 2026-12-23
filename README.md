# AETHER OS v3.0

**A single-file, zero-dependency, native PHP cyber-deck: server dashboard, task board, notes, and developer toolbox.**

AETHER OS runs from one `index.php` file, with **no database, no Composer, and no external CDN assets**.

---

## ✨ Features

| View | What it does |
| :--- | :--- |
| **Overview** | PHP and OS info, memory, disk, task progress, API latency and CPU load charts, and a backend PHP shell |
| **Tasks** | Kanban board (To do, In progress, Done) with drag-and-drop or arrow buttons |
| **Notes** | Add, search, pin, edit, delete, and export a JSON backup of notes and tasks |
| **Toolbox** | Encryption, hashing, encoding, JSON, JWT, regex, password, and UUID tools |
| **Focus** | Pomodoro timer (25-minute focus, 5 or 15-minute breaks) |
| **System** | Searchable list of loaded PHP extensions, OPcache status, and session request count |

Also included: command palette (`Ctrl+K` / `Cmd+K`), four themes (Cyan, Violet, Emerald, Amber), optional sound effects (off by default), an animated background that respects reduced-motion settings, and a mobile bottom navigation bar.

The interface text is in Indonesian.

---

## 🚀 Quick Start

### Requirements

* **PHP 8.1+**
* `openssl` extension (for AES-256-GCM)
* `mbstring` extension (recommended, for safe trimming of non-ASCII text)
* Write permission on the project folder (for `aether_data/`)

### Run Locally

```bash
git clone https://github.com/your-username/aether-os.git
cd aether-os
php -S 127.0.0.1:8000
```

Open <http://127.0.0.1:8000>. You can also place `index.php` in `htdocs` (XAMPP), `www` (Laragon/WAMP), or an Apache/Nginx document root.

---

## ⚙️ Configuration

| Environment variable | Default | Description |
| :--- | :--- | :--- |
| `AETHER_PASS` | empty (no login) | Password required to open the app |
| `AETHER_TZ` | `Asia/Jakarta` | Server timezone used for timestamps |

```bash
AETHER_PASS="use-a-long-random-password" AETHER_TZ="Asia/Makassar" php -S 127.0.0.1:8000
```

---

## 🖥️ Terminal Commands

| Command | Description |
| :--- | :--- |
| `help` | List commands |
| `sysinfo`, `neofetch` | Show PHP, OS, memory, extension count, and server software |
| `bench` | Run 150,000 SHA-256 rounds |
| `calc <expression>` | Evaluate `+ - * / % ^ ( )` without `eval()` |
| `hash <text>` | SHA-256 digest |
| `uuid` | Generate a UUIDv4 |
| `passgen [length]` | Generate a password (8–64 characters, default 20) |
| `todo <text>` | Add a task |
| `note <text>` | Add a note |
| `ext [filter]` | List PHP extensions |
| `ip` | Show client IP and User-Agent |
| `date` | Show server date and timezone |
| `goto <view>` | Switch view |
| `theme <name>` | Change theme |
| `history` | Show command history |
| `clear` | Clear the terminal |

Use `↑` / `↓` for history and `Tab` to autocomplete.

---

## 🧰 Toolbox

* **Encryption:** AES-256-GCM encrypt/decrypt, with a key derived by PBKDF2-SHA256 (210,000 iterations, random salt and IV)
* **Hashing:** bcrypt hash and verify, HMAC-SHA256, MD5, SHA-1, SHA-256, SHA-512
* **Encoding:** Base64 and URL encode/decode
* **Developer:** JSON formatter, JWT decoder (does **not** verify signatures), PCRE regex tester
* **Generators:** password and UUIDv4

MD5 and SHA-1 are provided for checksums and compatibility only. Do not use them for security.

---

## 🧭 Internal API

Requests are routed through `?api=<endpoint>` and return JSON. Every `POST` must send the session's CSRF token in the `X-CSRF-Token` header. When `AETHER_PASS` is set, every endpoint except `login` requires an authenticated session.

| Endpoint | Method | Body / description |
| :--- | :--- | :--- |
| `login` | `POST` | `{"password": "..."}` |
| `logout` | `POST` | Ends the session |
| `telemetry` | `GET` | Runtime, memory, disk, and load data |
| `extensions` | `GET` | Loaded extensions and versions |
| `data` | `GET` | All notes and tasks |
| `note` | `POST` | `{"op": "add\|edit\|pin\|delete", "id": "...", "text": "..."}` |
| `task` | `POST` | `{"op": "add\|move\|delete", "id": "...", "col": "todo\|doing\|done", "text": "..."}` |
| `tool` | `POST` | `{"tool": "...", "key": "...", "text": "..."}` |
| `terminal` | `POST` | `{"cmd": "bench"}` |

---

## 💾 Data Storage

Notes and tasks are saved in `aether_data/store.php`, created automatically. The file starts with `<?php exit; ?>`, so requesting it through a PHP-enabled server returns nothing.

* The data is **not encrypted** on disk.
* All visitors share the same data. This is a single-user app.
* Back up this file to keep your data, and add `aether_data/` to `.gitignore`.

---

## 🔒 Security

Built in:

* CSRF protection on all `POST` requests
* `HttpOnly` and `SameSite=Strict` session cookies
* Content Security Policy and anti-framing headers
* Per-session limit of 60 actions per 10 seconds
* 64 KB request body limit

Before exposing it to the internet:

1. Set `AETHER_PASS`. Without it, anyone can read your data and server details.
2. Serve it over HTTPS.
3. Use Apache or Nginx with PHP-FPM, not the built-in development server.
4. Add rate limiting at the web server. The built-in limit is tied to the session, so a client can bypass it by starting a new one.

---

## ⬆️ Upgrading from v2

* Encryption changed from AES-256-CBC to AES-256-GCM. **v2 ciphertext cannot be decrypted in v3**, so decrypt it with v2 first.
* Notes stored in the v2 session are not migrated.
* The `crypto` endpoint is replaced by `tool`, and `notes` by `data` and `note`.

---

## 📄 License

This project is open-source and available under the [MIT License](LICENSE).
