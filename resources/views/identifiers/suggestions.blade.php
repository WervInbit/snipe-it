<style nonce="{{ csrf_token() }}">
    .identifier-suggestions {
        position: fixed;
        z-index: 1100;
        overflow-y: auto;
        overscroll-behavior: contain;
        box-shadow: 0 4px 14px rgba(0,0,0,.18);
        border-radius: 4px;
        margin: 0;
    }
    .identifier-suggestions a { display: block; overflow-wrap: anywhere; }
    .identifier-suggestions mark { padding: 0; background-color: #ffe193; color: #202020; }
</style>
<script nonce="{{ csrf_token() }}">
(function () {
    const url = @json(route('identifiers.suggestions'));
    const labels = {
        asset: @json(trans('general.asset')),
        component: @json(trans('general.component')),
        all: @json(trans('identifiers.show_all'))
    };

    function highlight(node, text, query) {
        text = text || '';
        const index = text.toUpperCase().indexOf(query.toUpperCase());
        if (index < 0) {
            node.append(text);
            return;
        }
        const match = document.createElement('mark');
        match.textContent = text.slice(index, index + query.length);
        node.append(text.slice(0, index), match, text.slice(index + query.length));
    }

    document.querySelectorAll('#tagSearch, #scan-manual-code').forEach(function (input) {
        const list = document.createElement('div');
        list.id = input.id + '-suggestions';
        list.className = 'identifier-suggestions list-group';
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', input.placeholder);
        list.hidden = true;
        document.body.append(list);
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-controls', list.id);
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-autocomplete', 'list');
        let timer, pending, selected = -1;

        function close() {
            clearTimeout(timer);
            if (pending) pending.abort();
            list.hidden = true;
            list.replaceChildren();
            selected = -1;
            input.removeAttribute('aria-activedescendant');
            input.setAttribute('aria-expanded', 'false');
        }

        function position() {
            if (list.hidden) return;
            const rect = input.getBoundingClientRect();
            const width = Math.min(420, window.innerWidth - 16);
            const above = window.innerHeight - rect.bottom < 150 && rect.top > window.innerHeight - rect.bottom;
            list.style.width = width + 'px';
            list.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - width - 8)) + 'px';
            list.style.top = above ? 'auto' : rect.bottom + 'px';
            list.style.bottom = above ? (window.innerHeight - rect.top) + 'px' : 'auto';
            list.style.maxHeight = Math.min(400, (above ? rect.top : window.innerHeight - rect.bottom) - 8) + 'px';
        }

        function option(href) {
            const link = document.createElement('a');
            link.id = list.id + '-' + list.children.length;
            link.href = href;
            link.className = 'list-group-item';
            link.setAttribute('role', 'option');
            link.tabIndex = -1;
            list.append(link);
            return link;
        }

        function show(data, query) {
            if (!data.items.length) return;
            data.items.forEach(function (item) {
                const link = option(item.url);
                const tag = document.createElement('strong');
                highlight(tag, item.tag, query);
                link.append(tag, ' · ');
                highlight(link, item.serial, query);
                const detail = document.createElement('small');
                detail.textContent = [labels[item.type], item.model, item.status].filter(Boolean).join(' · ');
                link.append(document.createElement('br'), detail);
            });
            option(data.all).textContent = labels.all.replace(':count', data.total);
            list.hidden = false;
            list.scrollTop = 0;
            input.setAttribute('aria-expanded', 'true');
            position();
        }

        input.addEventListener('input', function (event) {
            close();
            const query = input.value.trim();
            if (event.isComposing || Array.from(query).length < 4) return;
            timer = setTimeout(async function () {
                pending = new AbortController();
                const signal = pending.signal;
                try {
                    const response = await fetch(url + '?q=' + encodeURIComponent(query), {
                        signal, headers: { Accept: 'application/json' }
                    });
                    if (!response.ok) return;
                    const data = await response.json();
                    if (!signal.aborted && input.value.trim() === query && input === document.activeElement) {
                        show(data, query);
                    }
                } catch (_) {
                    // Enter still submits the ordinary exact lookup if suggestions fail.
                }
            }, 250);
        });
        input.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' || event.key === 'Tab') {
                close();
                return;
            }
            if (list.hidden || event.isComposing) return;
            const rows = list.children;
            if (event.key === 'Enter' && selected >= 0) {
                event.preventDefault();
                rows[selected].click();
            } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (selected >= 0) {
                    rows[selected].classList.remove('active');
                    rows[selected].setAttribute('aria-selected', 'false');
                }
                selected = event.key === 'ArrowDown' ? (selected + 1) % rows.length
                    : (selected <= 0 ? rows.length : selected) - 1;
                rows[selected].classList.add('active');
                rows[selected].setAttribute('aria-selected', 'true');
                input.setAttribute('aria-activedescendant', rows[selected].id);
                rows[selected].scrollIntoView({block: 'nearest'});
            }
        });
        document.addEventListener('pointerdown', function (event) {
            if (event.target !== input && !list.contains(event.target)) close();
        });
        input.form.addEventListener('submit', close);
        window.addEventListener('resize', position);
        window.addEventListener('scroll', position, true);
    });
})();
</script>
