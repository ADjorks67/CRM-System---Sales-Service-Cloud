{{--
    Self-updating order pages. Include with:
    @include('partials.live-refresh', ['url' => route(...)])
--}}
@php($liveRefreshUrl = $url ?? null)
@if ($liveRefreshUrl)
<script>
(() => {
    const url = @json($liveRefreshUrl);
    const FAST_MS = 20000;
    const SLOW_MS = 60000;
    const QUIET_MS = 10 * 60 * 1000;
    const CLOSED_MAX_CHECKS = 30;
    const CLOSED_STATUSES = ['completed', 'cancelled'];

    let timer = null;
    let delay = FAST_MS;
    let quietMs = 0;
    let closedChecks = 0;
    let lastVersion = null;
    let lastEtag = null;
    let hadError = false;
    let busy = false;
    let stopped = false;

    const typing = () => {
        const el = document.activeElement;
        return !!(el && el.closest && el.closest('input, textarea, select, [contenteditable="true"]'));
    };

    const showBar = () => {
        if (document.getElementById('relata-live-bar')) return;
        const bar = document.createElement('div');
        bar.id = 'relata-live-bar';
        bar.setAttribute('role', 'status');
        bar.style.cssText = 'position:fixed;left:50%;bottom:1rem;transform:translateX(-50%);z-index:80;display:flex;align-items:center;gap:.75rem;padding:.55rem .9rem;border-radius:.6rem;border:1px solid var(--border,#d0d0d0);background:var(--surface,#fff);color:var(--text,#1a1a1a);box-shadow:0 4px 16px rgba(0,0,0,.15);font-size:.85rem';
        const label = document.createElement('span');
        label.textContent = 'Updated.';
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.textContent = 'Tap to refresh';
        btn.style.cssText = 'border:1px solid var(--border,#d0d0d0);background:transparent;color:inherit;border-radius:.4rem;padding:.2rem .6rem;font:inherit;cursor:pointer';
        btn.addEventListener('click', () => window.location.reload());
        bar.append(label, btn);
        document.body.appendChild(bar);
    };

    const onChange = () => {
        quietMs = 0;
        closedChecks = 0;
        delay = FAST_MS;
        hadError = false;
        if (typing()) {
            showBar();
        } else {
            window.location.reload();
        }
    };

    const schedule = () => {
        if (stopped || timer !== null) return;
        timer = window.setTimeout(tick, delay);
    };

    const tick = async () => {
        timer = null;
        if (stopped || document.hidden || busy) {
            schedule();
            return;
        }
        busy = true;
        try {
            const headers = {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            };
            if (lastEtag) headers['If-None-Match'] = lastEtag;
            const res = await fetch(url, { headers, credentials: 'same-origin' });
            if (res.status === 304) {
                quiet();
            } else if (res.ok) {
                const etag = res.headers.get('ETag');
                if (etag) lastEtag = etag;
                const data = await res.json();
                hadError = false;
                if (lastVersion === null) {
                    lastVersion = data.version;
                    if (CLOSED_STATUSES.includes(data.status)) {
                        closedChecks = 1;
                        delay = SLOW_MS;
                    } else {
                        quiet();
                    }
                } else if (data.version !== lastVersion) {
                    lastVersion = data.version;
                    onChange();
                    return;
                } else {
                    quiet();
                }
                if (CLOSED_STATUSES.includes(data.status)) {
                    closedChecks += 1;
                    delay = SLOW_MS;
                    if (closedChecks >= CLOSED_MAX_CHECKS) {
                        stopped = true;
                        return;
                    }
                }
            } else {
                hadError = true;
                delay = SLOW_MS;
            }
        } catch (e) {
            hadError = true;
            delay = SLOW_MS;
        } finally {
            busy = false;
        }
        schedule();
    };

    const quiet = () => {
        quietMs += delay;
        if (!hadError && quietMs >= QUIET_MS) {
            delay = SLOW_MS;
        } else if (!hadError) {
            delay = FAST_MS;
        }
    };

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            if (timer !== null) {
                window.clearTimeout(timer);
                timer = null;
            }
        } else {
            tick();
        }
    });

    tick();
})();
</script>
@endif
