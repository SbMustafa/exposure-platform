import { Passkeys } from '@laravel/passkeys';

const i18n = JSON.parse(document.getElementById('i18n')?.textContent || '{}');
const t = (key, replace = {}) => Object.entries(replace).reduce((s, [k, v]) => s.replace(`:${k}`, v), i18n[key] || key);
const locale = document.documentElement.lang || 'fr';

// Confirmation before destructive actions: <form data-confirm="...">. No inline handlers (strict CSP).
document.addEventListener('submit', (event) => {
    const message = event.target.dataset?.confirm;
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});

function showError(target, message) {
    const el = document.querySelector(target);
    if (el) {
        el.textContent = message;
        el.hidden = false;
    }
}

// Passkey sign-in.
document.querySelectorAll('[data-passkey-login]').forEach((button) => {
    if (!Passkeys.isSupported()) {
        button.hidden = true;
        return;
    }
    button.addEventListener('click', async () => {
        button.disabled = true;
        try {
            await Passkeys.verify();
            window.location.assign(button.dataset.redirect || '/tableau-de-bord');
        } catch (e) {
            showError(button.dataset.error, t('passkeyLoginError'));
        } finally {
            button.disabled = false;
        }
    });
});

// Passkey registration (security settings).
document.querySelectorAll('[data-passkey-register]').forEach((form) => {
    if (!Passkeys.isSupported()) {
        form.hidden = true;
        return;
    }
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const name = new FormData(form).get('name')?.toString().trim() || t('passkeyDefaultName');
        try {
            await Passkeys.register({ name });
            window.location.reload();
        } catch (e) {
            showError(form.dataset.error, t('passkeyRegisterError'));
        }
    });
});

// Password checker: the SHA-1 is computed in the browser, and only its first 5 characters are sent.
const checker = document.querySelector('[data-password-check]');
if (checker) {
    const result = document.querySelector(checker.dataset.result);
    checker.addEventListener('submit', async (event) => {
        event.preventDefault();
        const input = checker.querySelector('input[type=password]');
        const password = input.value;
        if (!password) return;

        const digest = await crypto.subtle.digest('SHA-1', new TextEncoder().encode(password));
        const hash = [...new Uint8Array(digest)].map((b) => b.toString(16).padStart(2, '0')).join('').toUpperCase();
        const prefix = hash.slice(0, 5);
        const suffix = hash.slice(5);
        input.value = '';

        result.hidden = false;
        result.className = 'mt-6 rounded-lg p-4 text-sm bg-slate-50 text-slate-700';
        result.textContent = t('checking');
        try {
            const response = await fetch(`https://api.pwnedpasswords.com/range/${prefix}`, { headers: { 'Add-Padding': 'true' } });
            const lines = (await response.text()).split('\n');
            const match = lines.map((l) => l.trim().split(':')).find(([s, c]) => s === suffix && Number(c) > 0);
            if (match) {
                const count = Number(match[1]).toLocaleString(locale);
                result.className = 'mt-6 rounded-lg p-4 text-sm bg-red-50 text-red-800 ring-1 ring-red-200';
                result.textContent = t('pwnedFound', { count });
            } else {
                result.className = 'mt-6 rounded-lg p-4 text-sm bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200';
                result.textContent = t('pwnedClean');
            }
        } catch (e) {
            result.textContent = t('pwnedError');
        }
    });
}

// Anti-bot proof of work: <form data-pow> gets a hidden "pow" field solved in the browser before submitting.
async function solveProofOfWork() {
    const response = await fetch('/anti-robot', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    const c = await response.json();
    const encoder = new TextEncoder();
    for (let n = 0; n <= c.max; n++) {
        const digest = await crypto.subtle.digest('SHA-256', encoder.encode(c.salt + n));
        const hex = [...new Uint8Array(digest)].map((b) => b.toString(16).padStart(2, '0')).join('');
        if (hex === c.challenge) {
            return btoa(JSON.stringify({ ...c, number: n }));
        }
    }
    throw new Error('unsolved');
}

document.querySelectorAll('form[data-pow]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        const field = form.querySelector('input[name=pow]');
        if (field.value) return;
        event.preventDefault();
        const button = form.querySelector('button[type=submit], button:not([type])');
        const label = button?.textContent;
        if (button) {
            button.disabled = true;
            button.textContent = form.dataset.powLabel || t('checking');
        }
        try {
            field.value = await solveProofOfWork();
            form.submit();
        } catch (e) {
            if (button) {
                button.disabled = false;
                button.textContent = label;
            }
        }
    });
});

// Live scan status: while an analysis runs, poll the status endpoint and refresh the page when it is done.
const live = document.querySelector('[data-live-scan]');
if (live && live.dataset.scanning === '1') {
    const label = live.querySelector('[data-live-scan-label]');
    let tries = 0;
    const poll = async () => {
        tries++;
        try {
            const res = await fetch(live.dataset.url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const data = await res.json();
            if (data.scanning === 0) {
                if (label) label.textContent = t('scanDone');
                setTimeout(() => window.location.reload(), 600);
                return;
            }
        } catch (e) {
            // network hiccup: try again
        }
        // Every 3 s for 2 minutes, then every 15 s (long domain scans).
        setTimeout(poll, tries < 40 ? 3000 : 15000);
    };
    setTimeout(poll, 3000);
}

// Theme switching: persist to localStorage + cookie (instant, works for guests) and, when signed in,
// to the server. <button data-set-theme="light|dark|system">.
function applyTheme(t) {
    const dark = t === 'dark' || (t === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.classList.toggle('dark', dark);
    document.querySelectorAll('[data-set-theme]').forEach((b) =>
        b.setAttribute('aria-pressed', b.dataset.setTheme === t ? 'true' : 'false'));
}
document.querySelectorAll('[data-set-theme]').forEach((btn) => {
    btn.addEventListener('click', () => {
        const t = btn.dataset.setTheme;
        try { localStorage.setItem('theme', t); } catch (e) {}
        document.cookie = 'theme=' + t + ';path=/;max-age=' + 60 * 60 * 24 * 365 + ';samesite=lax';
        applyTheme(t);
        const url = btn.closest('[data-theme-switch]')?.dataset.themeUrl;
        const token = document.querySelector('meta[name=csrf-token]')?.content;
        if (url && token) {
            fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, Accept: 'application/json' }, credentials: 'same-origin', body: JSON.stringify({ theme: t }) }).catch(() => {});
        }
    });
});
// Reflect the current choice on load.
(function () {
    try {
        const t = localStorage.getItem('theme') || (document.cookie.match(/(?:^|; )theme=([^;]+)/) || [])[1] || 'system';
        document.querySelectorAll('[data-set-theme]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.setTheme === t ? 'true' : 'false'));
    } catch (e) {}
})();

// Lightweight tabs: a [data-tabs] group with [data-tab="x"] buttons and [data-panel="x"] panels.
document.querySelectorAll('[data-tabs]').forEach((group) => {
    const tabs = [...group.querySelectorAll('[data-tab]')];
    const panels = [...group.querySelectorAll('[data-panel]')];
    const select = (key) => {
        tabs.forEach((t) => t.setAttribute('aria-selected', t.dataset.tab === key ? 'true' : 'false'));
        panels.forEach((p) => { p.hidden = p.dataset.panel !== key; });
    };
    tabs.forEach((tab) => tab.addEventListener('click', () => select(tab.dataset.tab)));
});
