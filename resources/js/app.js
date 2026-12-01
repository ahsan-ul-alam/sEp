import Alpine from 'alpinejs';

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

/**
 * JSON-aware fetch wrapper with CSRF protection.
 */
window.http = async (url, { method = 'GET', body = null, headers = {} } = {}) => {
    const options = {
        method,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrfToken(),
            ...headers,
        },
        credentials: 'same-origin',
    };

    if (body instanceof FormData) {
        options.body = body;
    } else if (body !== null) {
        options.headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(body);
    }

    let response;

    try {
        response = await fetch(url, options);
    } catch (error) {
        return { ok: false, status: 0, data: { message: 'Network error. Please check your connection and try again.' } };
    }

    let data = {};
    const type = response.headers.get('content-type') || '';

    if (type.includes('application/json')) {
        data = await response.json();
    }

    if (response.status === 419) {
        data.message = 'Your session has expired. Please refresh the page.';
    } else if (response.status === 429 && !data.message) {
        data.message = 'Too many requests. Please wait a moment and try again.';
    } else if (response.status >= 500 && !data.message) {
        data.message = 'Something went wrong on the server. Please try again.';
    }

    return { ok: response.ok, status: response.status, data };
};

document.addEventListener('alpine:init', () => {
    Alpine.store('theme', {
        dark: document.documentElement.classList.contains('dark'),
        toggle() {
            this.dark = !this.dark;
            document.documentElement.classList.toggle('dark', this.dark);
            localStorage.setItem('theme', this.dark ? 'dark' : 'light');
        },
    });

    Alpine.store('toasts', {
        items: [],
        push(message, type = 'success') {
            if (!message) {
                return;
            }
            const id = Date.now() + Math.random();
            this.items.push({ id, message, type });
            setTimeout(() => this.remove(id), 5000);
        },
        remove(id) {
            this.items = this.items.filter((toast) => toast.id !== id);
        },
    });

    Alpine.store('confirm', {
        open: false,
        title: '',
        message: '',
        danger: false,
        resolver: null,
        ask(message, { title = 'Please confirm', danger = false } = {}) {
            this.message = message;
            this.title = title;
            this.danger = danger;
            this.open = true;
            return new Promise((resolve) => (this.resolver = resolve));
        },
        answer(value) {
            this.open = false;
            this.resolver?.(value);
            this.resolver = null;
        },
    });

    /**
     * Progressive-enhancement AJAX form: inline validation errors, toast feedback, duplicate-submit prevention.
     */
    Alpine.data('ajaxForm', (options = {}) => ({
        busy: false,
        errors: {},
        async submit(event) {
            const form = event.target.closest('form');

            if (this.busy) {
                return;
            }

            if (form.dataset.confirm) {
                const confirmed = await Alpine.store('confirm').ask(form.dataset.confirm, {
                    danger: form.dataset.danger === 'true',
                });
                if (!confirmed) {
                    return;
                }
            }

            this.busy = true;
            this.errors = {};

            const { ok, status, data } = await window.http(form.action, {
                method: 'POST',
                body: new FormData(form, event.submitter),
            });

            this.busy = false;

            if (ok) {
                Alpine.store('toasts').push(data.message, 'success');
                form.dispatchEvent(new CustomEvent('ajax-success', { detail: data, bubbles: true }));

                if (data.redirect) {
                    window.location.assign(data.redirect);
                } else if (options.reload) {
                    window.location.reload();
                } else if (options.reset !== false) {
                    form.reset();
                }

                return;
            }

            if (status === 422 && data.errors) {
                this.errors = data.errors;
                const first = Object.values(data.errors)[0]?.[0];
                Alpine.store('toasts').push(first || data.message, 'error');
                this.$nextTick(() => form.querySelector('[aria-invalid="true"]')?.focus());

                return;
            }

            Alpine.store('toasts').push(data.message || 'Request failed.', 'error');
        },
        error(key) {
            return this.errors?.[key]?.[0] ?? null;
        },
    }));

    /**
     * AJAX filtering, search and pagination for list pages. Falls back to normal links/forms without JS.
     */
    Alpine.data('ajaxTable', () => ({
        loading: false,
        timer: null,
        init() {
            this.$el.addEventListener('click', (event) => {
                const link = event.target.closest('[data-table] a[href*="page="]');
                if (link) {
                    event.preventDefault();
                    this.load(link.href);
                }
            });
            window.addEventListener('popstate', () => this.load(window.location.href, false));
        },
        filter(event) {
            const form = event.target.closest('form');
            const params = new URLSearchParams(new FormData(form));
            [...params.keys()].forEach((key) => {
                if (params.get(key) === '') {
                    params.delete(key);
                }
            });
            this.load(`${form.action}?${params.toString()}`);
        },
        debounced(event) {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.filter(event), 350);
        },
        async load(url, push = true) {
            this.loading = true;

            try {
                const response = await fetch(url, {
                    headers: { 'X-Partial': '1', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });

                if (!response.ok) {
                    throw new Error('Failed');
                }

                this.$el.querySelector('[data-table]').innerHTML = await response.text();
                this.$dispatch('table-loaded');

                if (push) {
                    history.pushState({}, '', url);
                }
            } catch (error) {
                Alpine.store('toasts').push('Unable to load data. Please try again.', 'error');
            } finally {
                this.loading = false;
            }
        },
    }));

    /**
     * Bulk selection + action bar. Rows carry <input data-bulk-id value="ID" x-model="selected">.
     */
    Alpine.data('bulkSelect', (url) => ({
        selected: [],
        action: '',
        busy: false,
        skipped: [],
        visibleIds() {
            return [...this.$root.querySelectorAll('[data-bulk-id]')].map((el) => String(el.value));
        },
        allChecked() {
            const ids = this.visibleIds();
            return ids.length > 0 && ids.every((id) => this.selected.includes(id));
        },
        toggleAll(event) {
            const ids = this.visibleIds();
            this.selected = event.target.checked
                ? [...new Set([...this.selected, ...ids])]
                : this.selected.filter((id) => !ids.includes(id));
        },
        clear() {
            this.selected = [];
            this.action = '';
            this.skipped = [];
        },
        async apply() {
            if (this.busy || !this.action || this.selected.length === 0) {
                return;
            }

            const option = this.$refs.actionSelect.selectedOptions[0];
            const values = {};

            for (const input of this.$root.querySelectorAll(`[data-bulk-input="${this.action}"]`)) {
                if (input.required && input.value === '') {
                    input.focus();
                    Alpine.store('toasts').push(`${input.dataset.label} is required.`, 'error');
                    return;
                }
                values[input.name] = input.value;
            }

            const question = option.dataset.confirm || `Apply "${option.textContent.trim()}" to ${this.selected.length} selected item(s)?`;
            const confirmed = await Alpine.store('confirm').ask(question, { title: 'Bulk action', danger: option.dataset.danger === 'true' });

            if (!confirmed) {
                return;
            }

            this.busy = true;
            const { ok, data } = await window.http(url, { method: 'POST', body: { ids: this.selected, action: this.action, values } });
            this.busy = false;

            if (!ok) {
                const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                Alpine.store('toasts').push(first || data.message || 'Bulk action failed.', 'error');
                return;
            }

            Alpine.store('toasts').push(data.message, data.done > 0 ? 'success' : 'error');
            this.skipped = data.skipped || [];

            if (data.done > 0 && this.skipped.length === 0) {
                setTimeout(() => window.location.reload(), 700);
            }
        },
    }));

    /**
     * Notification bell with unread counter, lightweight polling and mark-as-read.
     */
    Alpine.data('notificationBell', (config) => ({
        open: false,
        count: config.count,
        items: [],
        loading: false,
        init() {
            setInterval(() => this.refreshCount(), 60000);
        },
        async refreshCount() {
            if (document.hidden) {
                return;
            }
            const { ok, data } = await window.http(config.countUrl);
            if (ok) {
                this.count = data.count;
            }
        },
        async toggle() {
            this.open = !this.open;
            if (this.open) {
                this.loading = true;
                const { ok, data } = await window.http(config.listUrl);
                this.loading = false;
                if (ok) {
                    this.items = data.notifications;
                    this.count = data.unread;
                }
            }
        },
        async markAll() {
            const { ok, data } = await window.http(config.markAllUrl, { method: 'POST' });
            if (ok) {
                this.items = this.items.map((item) => ({ ...item, read: true }));
                this.count = 0;
                Alpine.store('toasts').push(data.message);
            }
        },
        async openItem(item) {
            if (!item.read) {
                await window.http(item.read_url, { method: 'POST' });
                this.count = Math.max(0, this.count - 1);
            }
            if (item.url) {
                window.location.assign(item.url);
            } else {
                item.read = true;
            }
        },
    }));

    /**
     * Daily attendance card: live office-local clock, network status and sign in/out actions.
     */
    Alpine.data('attendanceCard', (config) => ({
        state: config.state,
        busy: false,
        clock: '',
        date: '',
        offset: new Date(config.serverNow).getTime() - Date.now(),
        init() {
            this.tick();
            setInterval(() => this.tick(), 1000);
        },
        tick() {
            const now = new Date(Date.now() + this.offset);
            this.clock = now.toLocaleTimeString('en-US', { timeZone: config.timezone, hour: '2-digit', minute: '2-digit', second: '2-digit' });
            this.date = now.toLocaleDateString('en-GB', { timeZone: config.timezone, weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' });
        },
        async refresh() {
            this.busy = true;
            const { ok, data } = await window.http(config.statusUrl);
            this.busy = false;
            if (ok) {
                this.state = data.state;
            } else {
                Alpine.store('toasts').push(data.message, 'error');
            }
        },
        async act(action) {
            if (this.busy) {
                return;
            }
            if (action === 'sign-out') {
                const confirmed = await Alpine.store('confirm').ask('Are you sure you want to sign out for today?', { title: 'Sign out' });
                if (!confirmed) {
                    return;
                }
            }
            this.busy = true;
            const { ok, data } = await window.http(action === 'sign-in' ? config.signInUrl : config.signOutUrl, { method: 'POST' });
            this.busy = false;
            if (data.state) {
                this.state = data.state;
            }
            Alpine.store('toasts').push(data.message, ok ? 'success' : 'error');
        },
    }));
});

window.Alpine = Alpine;
Alpine.start();
