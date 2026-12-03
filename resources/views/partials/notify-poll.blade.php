@auth
    @if (auth()->user()?->company_id)
        <script>
        (function () {
            'use strict';

            var pollUrl = @json(route('notifications.poll'));
            var baseTitle = document.title;
            var after = '';
            var etag = null;
            var seen = {};
            var delay = 20000;
            var timer = null;
            var toastWrap = null;

            function $(id) { return document.getElementById(id); }

            function setBadge(id, count) {
                var el = $(id);
                if (!el) { return; }
                if (count > 0) {
                    el.textContent = count > 99 ? '99+' : String(count);
                    el.style.display = '';
                } else {
                    el.textContent = '';
                    el.style.display = 'none';
                }
            }

            function applyTitle(unread) {
                document.title = unread > 0 ? '(' + unread + ') ' + baseTitle : baseTitle;
            }

            function escapeHtml(text) {
                var div = document.createElement('div');
                div.textContent = text == null ? '' : String(text);
                return div.innerHTML;
            }

            function ensureToastWrap() {
                if (!toastWrap) {
                    toastWrap = document.createElement('div');
                    toastWrap.id = 'notify-toasts';
                    toastWrap.setAttribute('aria-live', 'polite');
                    toastWrap.style.cssText = 'position:fixed;top:1rem;right:1rem;z-index:100;display:flex;flex-direction:column;gap:0.5rem;max-width:24rem;pointer-events:none;';
                    document.body.appendChild(toastWrap);
                }
                return toastWrap;
            }

            function showToast(ev) {
                var wrap = ensureToastWrap();
                var el = document.createElement('div');
                el.className = 'pointer-events-auto flex items-start gap-2 rounded-lg border border-border bg-card px-4 py-3 text-sm text-text shadow-lg';
                el.style.cursor = 'pointer';

                var body = document.createElement('div');
                body.className = 'min-w-0 flex-1';
                body.innerHTML = '<p class="leading-snug">' + escapeHtml(ev.message) + '</p>' +
                    (ev.reference ? '<p class="mt-0.5 text-xs text-muted">' + escapeHtml(ev.reference) + '</p>' : '');

                var close = document.createElement('button');
                close.type = 'button';
                close.className = 'shrink-0 rounded p-0.5 text-muted hover:text-text';
                close.setAttribute('aria-label', 'Dismiss notification');
                close.innerHTML = '&times;';
                close.addEventListener('click', function (e) {
                    e.stopPropagation();
                    el.remove();
                });

                el.appendChild(body);
                el.appendChild(close);
                el.addEventListener('click', function () {
                    window.location.href = ev.open_url || ev.url || '#';
                });

                wrap.appendChild(el);
                setTimeout(function () { el.remove(); }, 10000);
            }

            function prependBellItem(ev) {
                var list = $('bell-list');
                if (!list) { return; }
                if (list.querySelector('[data-notify-empty]')) { list.innerHTML = ''; }

                var empty = list.querySelector('p');
                if (empty && list.children.length === 1) { list.innerHTML = ''; }

                var a = document.createElement('a');
                a.href = ev.open_url || ev.url || '#';
                a.className = 'block border-b border-border/60 px-3 py-2 text-text no-underline last:border-b-0 hover:bg-surface bg-secondary/5';
                a.setAttribute('data-notify-id', ev.id);
                a.innerHTML = '<p class="text-sm leading-snug">' + escapeHtml(ev.message) + '</p>' +
                    '<p class="mt-0.5 text-xs text-muted">' + escapeHtml(ev.reference || '') +
                    (ev.time ? ' · ' + escapeHtml(ev.time) : '') + '</p>';
                list.insertBefore(a, list.firstChild);

                while (list.children.length > 30) { list.removeChild(list.lastChild); }
            }

            function handle(data, isBaseline) {
                setBadge('nav-badge-orders', data.orders || 0);
                setBadge('nav-badge-payments', data.payments || 0);
                setBadge('bell-unread', data.unread || 0);
                applyTitle(data.unread || 0);

                if (data.latest) { after = data.latest; }
                if (data.events && data.events.length) {
                    data.events.forEach(function (ev) {
                        if (seen[ev.id]) { return; }
                        seen[ev.id] = true;
                        if (!isBaseline) {
                            showToast(ev);
                            prependBellItem(ev);
                        }
                    });
                }
                delay = 20000;
            }

            function schedule() {
                if (timer) { clearTimeout(timer); }
                if (document.hidden) { timer = null; return; }
                timer = setTimeout(poll, delay);
            }

            function poll() {
                if (document.hidden) { schedule(); return; }

                var headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
                if (etag) { headers['If-None-Match'] = etag; }

                fetch(pollUrl + (after ? '?after=' + encodeURIComponent(after) : ''), {
                    headers: headers,
                    credentials: 'same-origin',
                }).then(function (res) {
                    var newEtag = res.headers.get('ETag');
                    if (newEtag) { etag = newEtag; }
                    if (res.status === 304) { return null; }
                    if (!res.ok) { throw new Error('poll failed'); }
                    return res.json();
                }).then(function (data) {
                    if (data) { handle(data, after === ''); }
                }).catch(function () {
                    delay = Math.min(delay * 2, 60000);
                }).finally(schedule);
            }

            document.addEventListener('visibilitychange', function () {
                if (!document.hidden) { poll(); }
            });

            poll();
        })();
        </script>
    @endif
@endauth
