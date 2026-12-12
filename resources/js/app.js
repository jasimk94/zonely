import Alpine from 'alpinejs';

window.Alpine = Alpine;

// Confirm destructive actions: <form data-confirm="Are you sure?">
document.addEventListener('submit', (e) => {
    const msg = e.target?.dataset?.confirm;
    if (msg && !window.confirm(msg)) {
        e.preventDefault();
    }
});

// Copy-to-clipboard buttons: <button data-copy="text">
document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-copy]');
    if (!btn) return;
    try {
        await navigator.clipboard.writeText(btn.dataset.copy);
        const old = btn.textContent;
        btn.textContent = 'Copied';
        setTimeout(() => (btn.textContent = old), 1200);
    } catch (_) {}
});

// Inbox poller: Alpine component used by temporary inbox pages.
window.inboxPoller = (url, initial) => ({
    messages: initial,
    live: true,
    loading: false,
    async refresh() {
        if (!this.live) return;
        this.loading = true;
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' } });
            if (res.ok) {
                const json = await res.json();
                this.messages = json.data;
                this.live = json.live;
            }
        } finally {
            this.loading = false;
        }
    },
    init() {
        this.timer = setInterval(() => this.refresh(), 8000);
    },
});

Alpine.start();
