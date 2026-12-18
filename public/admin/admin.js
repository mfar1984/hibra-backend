// HibraOS admin: sidebar sections (open unless closed by hand), menu on small screens, confirmations,
// copy buttons and filters that apply when chosen. No inline scripts (CSP).
const shut = new Set(JSON.parse(localStorage.getItem('admin.closed') || '[]'));
document.querySelectorAll('.grp[data-grp]').forEach((g) => {
    const set = (open) => {
        g.classList.toggle('open', open);
        g.setAttribute('aria-expanded', String(open));
        g.nextElementSibling.hidden = !open;
    };
    // The section of the page you are on always shows.
    if (shut.has(g.dataset.grp) && !g.nextElementSibling.querySelector('.on')) set(false);
    g.addEventListener('click', () => {
        const open = !g.classList.contains('open');
        set(open);
        open ? shut.delete(g.dataset.grp) : shut.add(g.dataset.grp);
        localStorage.setItem('admin.closed', JSON.stringify([...shut]));
    });
});
const burger = document.getElementById('burger');
if (burger) {
    burger.addEventListener('click', (e) => { e.stopPropagation(); document.body.classList.toggle('nav-open'); });
    document.addEventListener('click', (e) => { if (!e.target.closest('#side')) document.body.classList.remove('nav-open'); });
}
document.querySelectorAll('form[data-confirm]').forEach((f) => {
    f.addEventListener('submit', (e) => { if (!confirm(f.dataset.confirm)) e.preventDefault(); });
});
document.querySelectorAll('[data-copy]').forEach((b) => {
    b.addEventListener('click', async () => {
        const t = document.getElementById(b.dataset.copy).textContent.replace(/\s+/g, '');
        try { await navigator.clipboard.writeText(t); b.textContent = 'Copied'; } catch { b.textContent = 'Select and copy'; }
    });
});
document.querySelectorAll('select[data-submit]').forEach((s) => s.addEventListener('change', () => s.form.submit()));
// Account form: role for the team, organisation for partners and customers.
const kind = document.querySelector('[data-kind]');
if (kind) {
    const sync = () => {
        const team = ['administrator', 'staff'].includes(kind.value);
        document.querySelectorAll('[data-team]').forEach((r) => { r.hidden = !team; });
        document.querySelectorAll('[data-outside]').forEach((r) => { r.hidden = team; });
        document.querySelectorAll('[data-for]').forEach((r) => { r.hidden = r.dataset.for !== kind.value; });
    };
    kind.addEventListener('change', sync);
    sync();
}

// Top bar: the bell, help and your menu open one at a time.
const pops = document.querySelectorAll('[data-pop]');
const closePops = (except) => pops.forEach((b) => {
    if (b === except) return;
    b.setAttribute('aria-expanded', 'false');
    document.getElementById(b.dataset.pop).hidden = true;
});
pops.forEach((b) => b.addEventListener('click', (e) => {
    e.stopPropagation();
    const box = document.getElementById(b.dataset.pop);
    closePops(b);
    const res = document.getElementById('search-out'); if (res) res.hidden = true;
    box.hidden = !box.hidden;
    b.setAttribute('aria-expanded', String(!box.hidden));
}));
document.addEventListener('click', (e) => { if (!e.target.closest('.drop')) closePops(null); });
// "Mark all read" without leaving the page.
const seen = document.getElementById('seen-form');
if (seen) {
    seen.addEventListener('submit', async (e) => {
        e.preventDefault();
        const r = await fetch(seen.action, { method: 'POST', body: new FormData(seen), headers: { Accept: 'application/json' } });
        if (r.ok) {
            document.querySelectorAll('.nt.unread').forEach((n) => n.classList.remove('unread'));
            document.getElementById('bell-n')?.remove();
            seen.remove();
        }
    });
}
// Search: Ctrl K (or /) from anywhere, arrows to move, Enter to open.
const sbox = document.getElementById('search');
if (sbox) {
    const q = document.getElementById('search-q');
    const out = document.getElementById('search-out');
    let timer = null; let last = '';
    const links = () => [...out.querySelectorAll('a')];
    const move = (d) => {
        const l = links(); if (!l.length) return;
        const i = l.findIndex((a) => a.classList.contains('on'));
        l.forEach((a) => a.classList.remove('on'));
        const n = l[(i + d + l.length) % l.length]; n.classList.add('on'); n.scrollIntoView({ block: 'nearest' });
    };
    const el = (tag, text, cls) => { const x = document.createElement(tag); if (text) x.textContent = text; if (cls) x.className = cls; return x; };
    const run = async () => {
        const v = q.value.trim();
        if (v === last) return; last = v;
        if (v.length < 2) { out.hidden = true; return; }
        const r = await fetch(sbox.dataset.url + '?q=' + encodeURIComponent(v), { headers: { Accept: 'application/json' } });
        if (!r.ok || q.value.trim() !== v) return;
        const { groups } = await r.json();
        out.replaceChildren();
        if (!groups.length) out.append(el('p', 'Nothing found for "' + v + '".', 'none'));
        groups.forEach((g) => {
            out.append(el('h5', g.title));
            g.items.forEach((it) => {
                const a = el('a'); a.href = it.href;
                a.append(el('span', it.text)); if (it.note) a.append(el('small', it.note));
                out.append(a);
            });
        });
        out.hidden = false;
    };
    q.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(run, 200); });
    q.addEventListener('focus', () => { if (out.childElementCount && q.value.trim().length >= 2) out.hidden = false; });
    q.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown') { e.preventDefault(); move(1); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
        else if (e.key === 'Enter') { const a = out.querySelector('a.on') || out.querySelector('a'); if (a) { e.preventDefault(); location.href = a.href; } }
        else if (e.key === 'Escape') { out.hidden = true; q.blur(); sbox.classList.remove('open'); }
    });
    sbox.addEventListener('click', (e) => { e.stopPropagation(); closePops(null); sbox.classList.add('open'); q.focus(); });
    document.addEventListener('click', () => { out.hidden = true; sbox.classList.remove('open'); });
    document.addEventListener('keydown', (e) => {
        const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName);
        if ((e.key === 'k' && (e.ctrlKey || e.metaKey)) || (e.key === '/' && !typing)) {
            e.preventDefault(); closePops(null); sbox.classList.add('open'); q.focus(); q.select();
        } else if (e.key === 'Escape') { closePops(null); }
    });
}
// Lists with their name inside the box: as wide as the chosen option, not the longest.
const fit = (s) => {
    const c = fit.c || (fit.c = document.createElement('canvas').getContext('2d'));
    const st = getComputedStyle(s);
    c.font = `${st.fontWeight} ${st.fontSize} ${st.fontFamily}`;
    s.style.width = Math.ceil(c.measureText(s.options[s.selectedIndex]?.text || '').width + 32) + 'px';
};
document.querySelectorAll('.sel select').forEach((s) => { fit(s); s.addEventListener('change', () => fit(s)); });
