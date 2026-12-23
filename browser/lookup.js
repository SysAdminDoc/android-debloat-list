/* SPDX-License-Identifier: AGPL-3.0-or-later */
/* Package search and the list checker. Both run in the page: nothing is sent, and nothing is stored. */
/* global path_to_root */
'use strict';

(function lookup() {
    const PAGE_SIZE = 50;
    const byId = id => document.getElementById(id);
    let loading;

    /* The package list is a script because browsers won't fetch() a file opened from disk. */
    function loadPackages() {
        loading ??= new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = path_to_root + 'packages.js';
            script.onload = () => resolve(prepare(window.adl_packages));
            script.onerror = () => {
                loading = undefined;
                script.remove();
                reject(new Error('The package list didn\'t load. Keep the reference folder together, then open this page again.'));
            };
            document.head.append(script);
        });
        return loading;
    }

    function prepare(data) {
        const entry = (id, label, level, category, text, url) => ({
            id, label, level, category, text, url,
            lowerId: id.toLowerCase(),
            lowerLabel: label.toLowerCase(),
            parts: id.toLowerCase().split(/[._-]/),
        });
        const packages = data.packages.map(([id, label, level, category, text, page]) =>
            entry(id, label, level, category, text, 'bloatware/' + encodeURIComponent(page ?? id) + '.html'));
        const pages = data.pages.map(([title, url, text]) => entry('', title, '', '', text, url));
        return {
            levels: data.levels,
            categories: data.categories,
            entries: packages.concat(pages),
            known: new Map(packages.map(item => [item.id, item])),
        };
    }

    function element(tag, properties = {}, ...children) {
        const node = Object.assign(document.createElement(tag), properties);
        node.append(...children);
        return node;
    }

    function tags(data, item) {
        const level = element('span', {}, data.levels[item.level]);
        level.dataset.tag = item.level;
        return element('span', {className: 'tags'}, level, element('span', {}, data.categories[item.category]));
    }

    /* A whole name beats part of a name, and any name beats a word in the notes. Lower is better. */
    function rank(item, query, lower, terms, words) {
        if (item.id === query) return 0;
        if (item.lowerId === lower) return 1;
        if (item.lowerLabel === lower) return 2;
        if (item.parts.includes(lower)) return 3;
        if (item.parts.some(part => part.startsWith(lower)) || item.lowerId.includes('.' + lower)) return 4;
        if ((' ' + item.lowerLabel).includes(' ' + lower)) return 5;
        if (item.lowerId.includes(lower)) return 6;
        if (terms.every(term => item.lowerId.includes(term) || item.lowerLabel.includes(term))) return 7;
        if (terms.every((term, i) => item.lowerId.includes(term) || item.lowerLabel.includes(term) || words[i].test(item.text))) return 8;
        return -1;
    }

    function find(data, query, level, category) {
        const lower = query.toLowerCase();
        const terms = lower.split(/\s+/).filter(Boolean);
        const words = terms.map(term => new RegExp('(?<![\\p{L}\\p{N}])' + term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'iu'));
        const matches = [];
        for (const item of data.entries) {
            if (level && item.level !== level || category && item.category !== category) continue;
            const score = query ? rank(item, query, lower, terms, words) : item.id ? 0 : -1;
            if (score >= 0) matches.push([score, item]);
        }
        matches.sort(([a, x], [b, y]) => a - b || x.id.length - y.id.length || (x.id < y.id ? -1 : 1));
        return {terms, words, items: matches.map(([, item]) => item)};
    }

    /* Mark every place a search term occurs, without ever treating data as HTML. */
    function marked(text, terms) {
        if (!terms.length) return [text];
        const pattern = new RegExp('(' + terms.map(term => term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|') + ')', 'iu');
        return text.split(pattern).map((piece, i) => i % 2 ? element('mark', {}, piece) : piece);
    }

    function snippet(item, words) {
        const at = Math.max(0, ...words.map(word => item.text.search(word)));
        let start = at < 80 ? 0 : item.text.lastIndexOf(' ', at - 40) + 1;
        const end = start + 180;
        return (start ? '… ' : '') + item.text.slice(start, end) + (end < item.text.length ? '…' : '');
    }

    function packageLink(item, terms = []) {
        const link = element('a', {href: path_to_root + item.url}, ...marked(item.label || item.id, terms));
        if (item.label && item.id) link.append(' ', element('code', {}, ...marked(item.id, terms)));
        return link;
    }

    function setUpSearch() {
        const toggle = byId('mdbook-search-toggle'), panel = byId('mdbook-search-wrapper'), input = byId('mdbook-searchbar');
        const level = byId('adl-level'), category = byId('adl-category'), more = byId('adl-more');
        const outer = byId('mdbook-searchresults-outer'), status = byId('mdbook-searchresults-header'), list = byId('mdbook-searchresults');
        let shown = PAGE_SIZE;

        // book.js asks this before it treats an arrow key as "next page".
        window.search = {hasFocus: () => panel.contains(document.activeElement)};

        function query() {
            return input.value.trim().replace(/^package:/i, '');
        }

        function links() {
            return [...list.querySelectorAll('a')];
        }

        async function update(limit = PAGE_SIZE) {
            shown = limit;
            const asked = [query(), level.value, category.value];
            if (!asked.some(Boolean)) {
                outer.classList.add('hidden');
                return;
            }
            outer.classList.remove('hidden');
            let data;
            try {
                if (!loading) status.textContent = 'Loading the package list…';
                data = await loadPackages();
            } catch (error) {
                status.textContent = error.message;
                return;
            }
            // Something newer was typed while the list loaded, and its own update is on the way.
            if (asked.join('\n') !== [query(), level.value, category.value].join('\n')) return;
            const {terms, words, items} = find(data, ...asked);
            const count = items.length.toLocaleString('en-US');
            status.textContent = !items.length ? 'Nothing here matches. A package that isn\'t listed hasn\'t been reviewed, so it isn\'t known to be safe to remove.'
                : (items.length === 1 ? '1 match.' : count + ' matches.') + (items.length > shown ? ' Showing the first ' + shown + '.' : '');
            list.replaceChildren(...items.slice(0, shown).map(item => element('li', {},
                packageLink(item, terms),
                ...item.id ? [tags(data, item)] : [],
                element('span', {className: 'teaser'}, ...marked(snippet(item, words), terms)))));
            more.classList.toggle('hidden', items.length <= shown);
        }

        function writeAddress(push) {
            const address = new URL(location.href);
            for (const [name, value] of [['search', input.value.trim()], ['level', level.value], ['category', category.value]]) {
                if (value) address.searchParams.set(name, value);
                else address.searchParams.delete(name);
            }
            if (address.href !== location.href) history[push ? 'pushState' : 'replaceState'](null, '', address);
        }

        function show(yes) {
            panel.classList.toggle('hidden', !yes);
            toggle.setAttribute('aria-expanded', String(yes));
        }

        function readAddress() {
            const values = new URL(location.href).searchParams;
            input.value = values.get('search') ?? '';
            level.value = values.get('level') ?? '';
            category.value = values.get('category') ?? '';
            // An unknown value leaves a select empty, so fall back to "all".
            level.value ||= '';
            category.value ||= '';
            show(Boolean(input.value || level.value || category.value));
            update();
        }

        function changed() {
            writeAddress(!new URL(location.href).searchParams.has('search'));
            update();
        }

        toggle.addEventListener('click', () => {
            show(panel.classList.contains('hidden'));
            if (panel.classList.contains('hidden')) return;
            window.scrollTo(0, 0);
            input.select();
            input.focus();
            loadPackages().catch(() => {});
        });
        byId('mdbook-searchbar-outer').addEventListener('submit', event => {
            event.preventDefault();
            links()[0]?.click();
        });
        input.addEventListener('input', changed);
        level.addEventListener('change', changed);
        category.addEventListener('change', changed);
        more.addEventListener('click', async () => {
            const next = shown;
            await update(shown + PAGE_SIZE);
            links()[next]?.focus();
        });
        panel.addEventListener('keydown', event => {
            const at = links().indexOf(event.target);
            if (event.key === 'Escape') {
                event.preventDefault();
                input.value = level.value = category.value = '';
                writeAddress(false);
                update();
                show(false);
                toggle.focus();
            } else if (event.key === 'ArrowDown' && (event.target === input || at >= 0) && links()[at + 1]) {
                event.preventDefault();
                links()[at + 1].focus();
            } else if (event.key === 'ArrowUp' && at >= 0) {
                event.preventDefault();
                (links()[at - 1] ?? input).focus();
            }
        });
        window.addEventListener('popstate', readAddress);
        readAddress();
    }

    /* Reads what `pm list packages` prints with any of its options, or plain package IDs. Line breaks can get lost on
       the way here, so one line may hold several. With -U, the numbers after uid: are separated by commas too. A line
       that starts with an ID is a list, and whatever else is on it goes to `skipped` so that nothing vanishes unseen.
       A line that starts with anything else is skipped whole, because a sentence can mention a package too. */
    function readList(text, known) {
        const ids = new Set(), skipped = [];
        const lines = text.replace(/(\suid:\d+)(,\d+)+/gi, '$1').replace(/\s(?=package:)/gi, '\n').split(/[\r\n,;]+/);
        for (const line of lines.map(part => part.trim()).filter(Boolean)) {
            const listed = /^package:/i.test(line);
            const words = line.replace(/^package:\s*(\/.*?\.(apk|apex)=)?/i, '') // with -f, the path comes first and may contain spaces
                .replace(/(^|\s)\/\S*\.(apk|apex)=/gi, '$1')
                .replace(/\s(uid:|installer=|versionCode:)\S*/gi, ' ')
                .split(/\s+/).map(word => word.replace(/^["'([{<*-]+|["')\]}>:.]+$/g, '')).filter(Boolean);
            // Past the first word, base.apk is a file. A single word without a dot only counts if it's listed or follows package:.
            const read = words.map((word, at) => known.has(word) || (/^[a-z]\w*(\.[a-z]\w*)*$/i.test(word)
                && (at ? word.includes('.') && !/\.apk$/i.test(word) : listed || word.includes('.'))));
            if (!read[0]) {
                skipped.push(line);
                continue;
            }
            words.filter((_, at) => read[at]).forEach(id => ids.add(id));
            const left = words.filter((_, at) => !read[at]).join(' ');
            if (left) skipped.push(left);
        }
        return {ids: [...ids], skipped};
    }

    function setUpChecker(form) {
        const input = form.querySelector('textarea'), status = byId('adl-check-status'), results = byId('adl-check-results');
        const plural = (count, one, many) => count.toLocaleString('en-US') + ' ' + (count === 1 ? one : many);

        form.addEventListener('submit', async event => {
            event.preventDefault();
            results.replaceChildren();
            let data;
            try {
                data = await loadPackages();
            } catch (error) {
                status.textContent = error.message;
                return;
            }
            const {ids, skipped} = readList(input.value, data.known);
            const found = ids.map(id => data.known.get(id)).filter(Boolean);
            const unknown = ids.filter(id => !data.known.has(id)).sort();
            status.textContent = !ids.length ? 'No package IDs found. Paste one per line, such as package:com.android.systemui.'
                : `${plural(ids.length, 'package', 'packages')} read: ${found.length} in this list and ${unknown.length} not in this list.`
                    + (skipped.length ? ` ${plural(skipped.length, 'piece of text wasn\'t a package ID', 'pieces of text weren\'t package IDs')}.` : '');
            const section = (title, count, note, rows) => count && results.append(
                element('h2', {}, `${title} (${count})`), element('p', {}, note), element('ul', {}, ...rows));
            const notes = {
                delete: 'The entry recommends removal. Read its page and check that it fits your device.',
                replace: 'You\'ll lose a function you may want to replace first.',
                caution: 'Something is known to break, or not enough is known.',
                unsafe: 'Keep these installed.',
            };
            for (const [level, title] of Object.entries(data.levels)) {
                const items = found.filter(item => item.level === level)
                    .sort((a, b) => (a.lowerLabel || a.lowerId) < (b.lowerLabel || b.lowerId) ? -1 : 1);
                section(title, items.length, notes[level], items.map(item => element('li', {}, packageLink(item))));
            }
            section('Not in this list', unknown.length, 'Nobody has reviewed these here. That doesn\'t make them safe to remove.',
                unknown.map(id => element('li', {}, element('code', {}, id))));
            section('Text that was skipped', skipped.length, 'These didn\'t look like package IDs.',
                skipped.map(line => element('li', {}, element('code', {}, line))));
        });
        form.addEventListener('reset', () => {
            status.textContent = '';
            results.replaceChildren();
            input.focus();
        });
        form.hidden = false;
    }

    /* mdBook's toggle is a label, which a keyboard can't reach. The template has a button, and this makes it switch the
       checkbox that the page styles and book.js follow. */
    function setUpSidebarButton() {
        const checkbox = byId('mdbook-sidebar-toggle-anchor');
        byId('mdbook-sidebar-toggle').addEventListener('click', () => {
            checkbox.checked = !checkbox.checked;
            checkbox.dispatchEvent(new Event('change'));
        });
    }

    /* The sidebar holds categories, not packages, so a package page marks the category it belongs to. */
    function markSidebar() {
        const here = location.href.split(/[?#]/)[0].replace(/\/$/, '/index.html');
        const parent = document.querySelector('main .tags a')?.href ?? new URL(path_to_root + 'suggestions/index.html', location.href).href;
        const items = [...document.querySelectorAll('#mdbook-sidebar a')];
        const exact = items.find(link => link.href === here);
        if (exact) exact.setAttribute('aria-current', 'page');
        const active = exact ?? (/\/(bloatware|suggestions)\//.test(here) ? items.find(link => link.href === parent) : undefined);
        active?.classList.add('active');
    }

    /* A translated text opens in the reader's language, with the English one click below it. When the English has changed
       since, both stay open and the English comes first. */
    function openTranslations() {
        const base = tag => tag.toLowerCase().split('-')[0];
        for (const block of document.querySelectorAll('.translated')) {
            const texts = [...block.children], english = texts[0];
            for (const wanted of navigator.languages) {
                const match = texts.find(text => text.lang.toLowerCase() === wanted.toLowerCase())
                    ?? texts.find(text => base(text.lang) === base(wanted));
                if (!match) continue;
                match.open = true;
                if (match !== english && !('outdated' in match.dataset)) {
                    english.open = false;
                    block.prepend(match);
                }
                break;
            }
        }
    }

    // book.js opens a shortcut list on "?". There are no shortcuts to list, and single-key ones get in the way of speech input.
    window.addEventListener('keydown', event => {
        if (event.key === '?') event.stopPropagation();
    }, true);

    markSidebar();
    openTranslations();
    setUpSidebarButton();
    setUpSearch();
    const checker = byId('adl-check');
    if (checker) setUpChecker(checker);
})();
