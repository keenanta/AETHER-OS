// =========================================================================
// 1. SYNTHETIC WEB AUDIO SFX (Zero external files)
// =========================================================================
let sfxOn = true;
const AudioCtx = window.AudioContext || window.webkitAudioContext;
let audioCtx = null;

function beep(freq = 660, dur = 0.045, type = 'sine') {
    if (!sfxOn) return;
    try {
        if (!audioCtx) audioCtx = new AudioCtx();
        const o = audioCtx.createOscillator();
        const g = audioCtx.createGain();
        o.type = type;
        o.frequency.value = freq;
        g.gain.setValueAtTime(0.035, audioCtx.currentTime);
        g.gain.exponentialRampToValueAtTime(0.0001, audioCtx.currentTime + dur);
        o.connect(g);
        g.connect(audioCtx.destination);
        o.start();
        o.stop(audioCtx.currentTime + dur);
    } catch (e) { }
}

document.getElementById('sound-toggle').addEventListener('click', e => {
    sfxOn = !sfxOn;
    e.target.textContent = `SFX: ${sfxOn ? 'ON' : 'OFF'}`;
    beep(sfxOn ? 880 : 320, 0.06);
});

// =========================================================================
// 2. THEME SWITCHER & TABS
// =========================================================================
const themeColors = {
    cyan: '56,189,248',
    violet: '192,132,252',
    emerald: '52,211,153',
    amber: '251,191,36'
};
let activeRGB = themeColors.cyan;
let pulseBoost = 0;

document.querySelectorAll('.t-dot').forEach(dot => {
    dot.addEventListener('click', () => {
        document.querySelectorAll('.t-dot').forEach(d => d.classList.remove('active'));
        dot.classList.add('active');
        const t = dot.dataset.theme;
        document.documentElement.setAttribute('data-theme', t);
        activeRGB = themeColors[t];
        pulseBoost = 1;
        beep(740, 0.05);
    });
});

function switchView(name) {
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.toggle('active', b.dataset.view === name));
    document.querySelectorAll('.view').forEach(v => v.classList.toggle('active', v.id === `view-${name}`));
    if (name === 'extensions' && !allExts.length) loadExtensions();
    beep(520, 0.04);
}
document.querySelectorAll('.tab-btn').forEach(b => b.addEventListener('click', () => switchView(b.dataset.view)));

// =========================================================================
// 3. TELEMETRY & SPARKLINE
// =========================================================================
const latencyHistory = [];
const spark = document.getElementById('sparkline');
const sctx = spark.getContext('2d');

function drawSparkline() {
    const w = spark.width = spark.clientWidth * devicePixelRatio;
    const h = spark.height = spark.clientHeight * devicePixelRatio;
    sctx.clearRect(0, 0, w, h);
    if (latencyHistory.length < 2) return;
    const max = Math.max(...latencyHistory, 20);
    sctx.beginPath();
    sctx.strokeStyle = `rgb(${activeRGB})`;
    sctx.lineWidth = 2 * devicePixelRatio;
    latencyHistory.forEach((v, i) => {
        const x = (i / (latencyHistory.length - 1)) * w;
        const y = h - (v / max) * (h - 8 * devicePixelRatio) - 4 * devicePixelRatio;
        i === 0 ? sctx.moveTo(x, y) : sctx.lineTo(x, y);
    });
    sctx.stroke();
}

async function pollTelemetry() {
    const t0 = performance.now();
    try {
        const res = await fetch('?api=telemetry');
        const data = await res.json();
        const rtt = Math.round(performance.now() - t0);
        latencyHistory.push(rtt);
        if (latencyHistory.length > 26) latencyHistory.shift();

        document.getElementById('live-status').textContent = `${data.status} • ${rtt}ms`;
        document.getElementById('php-ver').textContent = data.php_version;
        document.getElementById('sapi').textContent = data.sapi;
        document.getElementById('os-info').textContent = data.os;
        document.getElementById('req-count').textContent = `${data.req_count} req`;
        document.getElementById('mem-used').textContent = `${data.mem_used_mb} MB`;
        document.getElementById('mem-peak').textContent = `${data.mem_peak_mb} MB`;
        document.getElementById('mem-bar').style.width = `${Math.min(100, (data.mem_used_mb / 16) * 100)}%`;
        document.getElementById('disk-pct').textContent = `${data.disk_pct}%`;
        document.getElementById('disk-free').textContent = `${data.disk_free_gb} GB`;
        document.getElementById('disk-bar').style.width = `${data.disk_pct}%`;
        document.getElementById('latency').textContent = `${rtt} ms`;
        document.getElementById('srv-time').textContent = data.server_time;
        drawSparkline();
    } catch (e) {
        document.getElementById('live-status').textContent = 'OFFLINE';
    }
}
pollTelemetry();
setInterval(pollTelemetry, 2200);

// =========================================================================
// 4. TERMINAL WITH HISTORY
// =========================================================================
const termOut = document.getElementById('term-out');
const termIn = document.getElementById('term-in');
const cmdHistory = [];
let histIdx = -1;

function appendLine(text, cls = 'line-info') {
    const el = document.createElement('div');
    el.className = cls;
    el.textContent = text;
    termOut.appendChild(el);
    termOut.scrollTop = termOut.scrollHeight;
}

async function runCmd(cmd) {
    cmd = cmd.trim();
    if (!cmd) return;
    cmdHistory.unshift(cmd);
    histIdx = -1;
    if (cmd.toLowerCase() === 'clear') {
        termOut.innerHTML = '';
        beep(400, 0.04);
        return;
    }
    appendLine(`$ ${cmd}`, 'line-cmd');
    const res = await fetch('?api=terminal', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            cmd
        })
    });
    const data = await res.json();
    appendLine(data.output, `line-${data.type}`);
    document.getElementById('exec-time').textContent = `exec: ${data.exec_ms}ms`;
    pulseBoost = 0.9;
    beep(data.type === 'error' ? 240 : 680, 0.05);
}

document.getElementById('term-form').addEventListener('submit', e => {
    e.preventDefault();
    runCmd(termIn.value);
    termIn.value = '';
});
termIn.addEventListener('keydown', e => {
    if (e.key === 'ArrowUp' && histIdx < cmdHistory.length - 1) {
        histIdx++;
        termIn.value = cmdHistory[histIdx];
        e.preventDefault();
    }
    if (e.key === 'ArrowDown') {
        histIdx = Math.max(-1, histIdx - 1);
        termIn.value = histIdx === -1 ? '' : cmdHistory[histIdx];
    }
});
document.querySelectorAll('.chip[data-cmd]').forEach(btn => btn.addEventListener('click', () => runCmd(btn.dataset.cmd)));

// =========================================================================
// 5. SESSION SCRATCHPAD
// =========================================================================
const noteList = document.getElementById('note-list');
const noteIn = document.getElementById('note-in');

function renderNotes(notes) {
    noteList.innerHTML = notes.map(n => `
    <div class="note-item">
      <div><div>${n.text}</div><div class="note-time">${n.time}</div></div>
      <button class="btn-del" data-id="${n.id}">&times;</button>
    </div>`).join('');
    noteList.querySelectorAll('.btn-del').forEach(b => b.addEventListener('click', async () => {
        const r = await fetch(`?api=notes&id=${encodeURIComponent(b.dataset.id)}`, {
            method: 'DELETE'
        });
        renderNotes((await r.json()).notes);
        beep(380, 0.04);
    }));
}
fetch('?api=notes').then(r => r.json()).then(d => renderNotes(d.notes));
document.getElementById('note-form').addEventListener('submit', async e => {
    e.preventDefault();
    if (!noteIn.value.trim()) return;
    const r = await fetch('?api=notes', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            text: noteIn.value
        })
    });
    noteIn.value = '';
    renderNotes((await r.json()).notes);
    beep(620, 0.04);
});

// =========================================================================
// 6. CRYPTO LAB
// =========================================================================
document.getElementById('crypto-run').addEventListener('click', async () => {
    const mode = document.getElementById('crypto-mode').value;
    const key = document.getElementById('crypto-key').value;
    const text = document.getElementById('crypto-in').value;
    const r = await fetch('?api=crypto', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            mode,
            key,
            text
        })
    });
    const d = await r.json();
    document.getElementById('crypto-out').value = d.result || d.error || '';
    document.getElementById('crypto-ms').textContent = d.exec_ms ? `Executed in ${d.exec_ms} ms` : 'Error';
    pulseBoost = 1;
    beep(d.error ? 240 : 820, 0.06);
});
document.getElementById('crypto-copy').addEventListener('click', () => {
    navigator.clipboard.writeText(document.getElementById('crypto-out').value);
    beep(900, 0.04);
});

// =========================================================================
// 7. EXTENSIONS EXPLORER
// =========================================================================
let allExts = [];

function renderExts(q = '') {
    const filtered = allExts.filter(e => e.name.toLowerCase().includes(q.toLowerCase()));
    document.getElementById('ext-total').textContent = `${filtered.length} / ${allExts.length} loaded`;
    document.getElementById('ext-grid').innerHTML = filtered.map(e => `
    <div class="ext-card"><span>${e.name}</span><span class="ext-ver">${e.version}</span></div>`).join('');
}
async function loadExtensions() {
    const d = await (await fetch('?api=extensions')).json();
    allExts = d.extensions;
    renderExts();
}
document.getElementById('ext-search').addEventListener('input', e => renderExts(e.target.value));

// =========================================================================
// 8. COMMAND PALETTE (Ctrl+K)
// =========================================================================
const paletteBg = document.getElementById('palette-bg');
const paletteIn = document.getElementById('palette-in');
const actions = [{
    label: 'Go to Overview',
    key: 'VIEW',
    fn: () => switchView('overview')
},
{
    label: 'Go to Crypto Lab (AES-256 / BCRYPT)',
    key: 'VIEW',
    fn: () => switchView('crypto')
},
{
    label: 'Go to PHP Extensions Explorer',
    key: 'VIEW',
    fn: () => switchView('extensions')
},
{
    label: 'Run Benchmark (150k SHA-256)',
    key: 'CMD',
    fn: () => {
        switchView('overview');
        runCmd('bench');
    }
},
{
    label: 'Generate UUIDv4',
    key: 'CMD',
    fn: () => {
        switchView('overview');
        runCmd('uuid');
    }
},
{
    label: 'Show System Info',
    key: 'CMD',
    fn: () => {
        switchView('overview');
        runCmd('sysinfo');
    }
},
{
    label: 'Clear Terminal',
    key: 'CMD',
    fn: () => runCmd('clear')
},
];

function renderPalette(q = '') {
    const list = actions.filter(a => a.label.toLowerCase().includes(q.toLowerCase()));
    document.getElementById('palette-list').innerHTML = list.map((a, i) => `
    <div class="p-item" data-idx="${i}"><span>${a.label}</span><span class="p-key">${a.key}</span></div>`).join('');
    document.querySelectorAll('.p-item').forEach((el, i) => el.addEventListener('click', () => {
        list[i].fn();
        togglePalette(false);
    }));
}

function togglePalette(open) {
    paletteBg.classList.toggle('open', open);
    if (open) {
        paletteIn.value = '';
        renderPalette();
        setTimeout(() => paletteIn.focus(), 20);
        beep(600, 0.04);
    }
}
document.getElementById('cmdk-btn').addEventListener('click', () => togglePalette(true));
paletteBg.addEventListener('click', e => {
    if (e.target === paletteBg) togglePalette(false);
});
paletteIn.addEventListener('input', e => renderPalette(e.target.value));
addEventListener('keydown', e => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        togglePalette(!paletteBg.classList.contains('open'));
    }
    if (e.key === 'Escape') togglePalette(false);
});

// =========================================================================
// 9. NEURAL CONSTELLATION CANVAS (Reactive + Theme-Aware)
// =========================================================================
const canvas = document.getElementById('neural-bg');
const ctx = canvas.getContext('2d');
let W, H, nodes = [];
const mouse = {
    x: -999,
    y: -999
};

function resize() {
    W = canvas.width = innerWidth;
    H = canvas.height = innerHeight;
}
addEventListener('resize', resize);
addEventListener('mousemove', e => {
    mouse.x = e.clientX;
    mouse.y = e.clientY;
});
addEventListener('mouseleave', () => {
    mouse.x = -999;
    mouse.y = -999;
});
resize();

const count = Math.min(80, Math.floor((W * H) / 17000));
for (let i = 0; i < count; i++) {
    nodes.push({
        x: Math.random() * W,
        y: Math.random() * H,
        vx: (Math.random() - 0.5) * 0.45,
        vy: (Math.random() - 0.5) * 0.45,
        r: Math.random() * 1.8 + 0.8
    });
}

function tick() {
    ctx.clearRect(0, 0, W, H);
    pulseBoost *= 0.94;
    for (let i = 0; i < nodes.length; i++) {
        const a = nodes[i];
        a.x += a.vx * (1 + pulseBoost * 1.8);
        a.y += a.vy * (1 + pulseBoost * 1.8);
        if (a.x < 0 || a.x > W) a.vx *= -1;
        if (a.y < 0 || a.y > H) a.vy *= -1;
        const dxm = a.x - mouse.x,
            dym = a.y - mouse.y,
            dm = Math.hypot(dxm, dym);
        if (dm < 140) {
            a.x += (dxm / dm) * 1.2;
            a.y += (dym / dm) * 1.2;
        }

        ctx.fillStyle = `rgba(${activeRGB}, ${0.55 + pulseBoost * 0.4})`;
        ctx.beginPath();
        ctx.arc(a.x, a.y, a.r + pulseBoost * 0.8, 0, Math.PI * 2);
        ctx.fill();

        for (let j = i + 1; j < nodes.length; j++) {
            const b = nodes[j],
                d = Math.hypot(a.x - b.x, a.y - b.y);
            if (d < 130) {
                ctx.strokeStyle = `rgba(${activeRGB}, ${(1 - d / 130) * (0.14 + pulseBoost * 0.2)})`;
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(a.x, a.y);
                ctx.lineTo(b.x, b.y);
                ctx.stroke();
            }
        }
    }
    requestAnimationFrame(tick);
}
tick();
