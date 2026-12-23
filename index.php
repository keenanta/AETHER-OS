<?php include_once 'function.php'; ?>
<!DOCTYPE html>
<html lang="en" data-theme="cyan">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>AETHER OS v2.0 // Native PHP Cyber-Deck</title>
    <link rel="stylesheet" href="style.css?v=<?php echo filemtime('style.css'); ?>">
</head>

<body>
    <canvas id="neural-bg"></canvas>
    <div class="glow-orb orb-1"></div>
    <div class="glow-orb orb-2"></div>

    <div class="shell">
        <header>
            <div class="brand">
                <div class="brand-mark">Æ</div>
                <div>
                    <h1>AETHER OS v2</h1>
                    <span>Native PHP Cyber-Deck</span>
                </div>
            </div>

            <div class="nav-tabs">
                <button class="tab-btn active" data-view="overview">Overview</button>
                <button class="tab-btn" data-view="crypto">Crypto Lab</button>
                <button class="tab-btn" data-view="extensions">Extensions</button>
            </div>

            <div class="controls">
                <div class="themes" title="Switch Theme">
                    <button class="t-dot active" data-theme="cyan" style="background:#38bdf8"></button>
                    <button class="t-dot" data-theme="violet" style="background:#c084fc"></button>
                    <button class="t-dot" data-theme="emerald" style="background:#34d399"></button>
                    <button class="t-dot" data-theme="amber" style="background:#fbbf24"></button>
                </div>
                <button class="icon-btn" id="sound-toggle">SFX: ON</button>
                <button class="icon-btn" id="cmdk-btn">Ctrl+K</button>
                <div class="status-pill"><span class="dot"></span><span id="live-status">SYNC...</span></div>
            </div>
        </header>

        <!-- VIEW 1: OVERVIEW -->
        <section class="view active" id="view-overview">
            <div class="bento">
                <div class="card span-3">
                    <div class="label">PHP Runtime <span id="sapi">-</span></div>
                    <div class="metric" id="php-ver">-</div>
                    <div class="sub" id="os-info">-</div>
                </div>
                <div class="card span-3">
                    <div class="label">RAM Footprint <span id="req-count">0 req</span></div>
                    <div class="metric" id="mem-used">-</div>
                    <div class="sub">Peak: <span id="mem-peak">-</span></div>
                    <div class="bar-track">
                        <div class="bar-fill" id="mem-bar"></div>
                    </div>
                </div>
                <div class="card span-3">
                    <div class="label">Disk Usage</div>
                    <div class="metric" id="disk-pct">-</div>
                    <div class="sub">Free: <span id="disk-free">-</span></div>
                    <div class="bar-track">
                        <div class="bar-fill" id="disk-bar"></div>
                    </div>
                </div>
                <div class="card span-3">
                    <div class="label">API Latency</div>
                    <div class="metric" id="latency">-</div>
                    <div class="sub">Server: <span id="srv-time">-</span></div>
                    <canvas id="sparkline"></canvas>
                </div>

                <div class="card span-7 terminal">
                    <div class="label"><span>Backend PHP Shell</span><span id="exec-time">ready</span></div>
                    <div class="chips">
                        <button class="chip" data-cmd="help">help</button>
                        <button class="chip" data-cmd="sysinfo">sysinfo</button>
                        <button class="chip" data-cmd="bench">bench</button>
                        <button class="chip" data-cmd="uuid">uuid</button>
                        <button class="chip" data-cmd="ext mb">ext mb</button>
                        <button class="chip" data-cmd="clear">clear</button>
                    </div>
                    <div class="term-output" id="term-out"><span class="line-info">AETHER Native PHP Shell v2.0
                            Use ↑ / ↓ for command history. Type 'help' to begin.
                            -----------------------------------------------------</span></div>
                    <form class="input-row" id="term-form">
                        <span class="prompt">php@aether:~$</span>
                        <input type="text" id="term-in" placeholder="Type command (bench, uuid, ext json)..." autocomplete="off" />
                        <button class="btn" type="submit">RUN</button>
                    </form>
                </div>

                <div class="card span-5">
                    <div class="label"><span>Session Scratchpad</span><span>$_SESSION</span></div>
                    <form class="input-row" id="note-form">
                        <input type="text" id="note-in" placeholder="Persist a note in PHP session..." autocomplete="off" />
                        <button class="btn" type="submit">ADD</button>
                    </form>
                    <div class="note-list" id="note-list"></div>
                </div>
            </div>
        </section>

        <!-- VIEW 2: CRYPTO LAB -->
        <section class="view" id="view-crypto">
            <div class="bento">
                <div class="card span-6">
                    <div class="label"><span>OpenSSL & Hashing Engine</span><span>PHP Native</span></div>
                    <div style="display:flex; gap:10px; margin-bottom:12px;">
                        <div class="input-row" style="flex:1">
                            <select id="crypto-mode">
                                <option value="encrypt">AES-256-CBC Encrypt</option>
                                <option value="decrypt">AES-256-CBC Decrypt</option>
                                <option value="bcrypt">Password Hash (BCRYPT)</option>
                                <option value="hmac">HMAC-SHA256 Sign</option>
                            </select>
                        </div>
                    </div>
                    <div class="input-row" style="margin-bottom:12px;">
                        <span class="prompt">KEY</span>
                        <input type="text" id="crypto-key" value="aether-quantum-key" />
                    </div>
                    <textarea id="crypto-in" placeholder="Enter plaintext or Base64 ciphertext..."></textarea>
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-top:12px;">
                        <span class="sub" id="crypto-ms">Ready</span>
                        <button class="btn" id="crypto-run">EXECUTE ON SERVER</button>
                    </div>
                </div>

                <div class="card span-6">
                    <div class="label"><span>Output Payload</span><button class="chip" id="crypto-copy">Copy</button></div>
                    <textarea id="crypto-out" readonly placeholder="Result from PHP backend will appear here..." style="min-height:215px; color: var(--ok);"></textarea>
                </div>
            </div>
        </section>

        <!-- VIEW 3: EXTENSIONS -->
        <section class="view" id="view-extensions">
            <div class="card">
                <div class="label"><span>Loaded PHP Extensions</span><span id="ext-total">-</span></div>
                <div class="input-row">
                    <span class="prompt">FILTER</span>
                    <input type="text" id="ext-search" placeholder="Search extension (e.g. pdo, curl, openssl, gd)..." />
                </div>
                <div class="ext-grid" id="ext-grid"></div>
            </div>
        </section>
    </div>

    <!-- COMMAND PALETTE -->
    <div class="palette-backdrop" id="palette-bg">
        <div class="palette">
            <input type="text" id="palette-in" placeholder="Type a command or jump to view..." autocomplete="off" />
            <div class="palette-list" id="palette-list"></div>
        </div>
    </div>

    <script src="main.js?v=<?php echo filemtime('main.js'); ?>"></script>
</body>

</html>
