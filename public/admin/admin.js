// HibraOS admin: folding sidebar groups, menu on small screens, confirmations,
// copy buttons and filters that apply when chosen. No inline scripts (CSP).
document.querySelectorAll('.grp').forEach((g) => {
    g.addEventListener('click', () => {
        const open = !g.classList.contains('open');
        g.classList.toggle('open', open);
        g.setAttribute('aria-expanded', String(open));
        g.nextElementSibling.hidden = !open;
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
    };
    kind.addEventListener('change', sync);
    sync();
}
