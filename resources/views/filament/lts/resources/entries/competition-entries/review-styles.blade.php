<style>
    .ltsr { --ltsr-border:#e2e8f0; --ltsr-muted:#64748b; --ltsr-text:#0f172a; --ltsr-surface:#fff; --ltsr-soft:#f8fafc; --ltsr-strong:#0f172a; color:var(--ltsr-text); font-size:.875rem; line-height:1.45; }
    .dark .ltsr { --ltsr-border:#374151; --ltsr-muted:#9ca3af; --ltsr-text:#e5e7eb; --ltsr-surface:#111827; --ltsr-soft:rgba(31,41,55,.55); --ltsr-strong:#fff; }
    .ltsr * { box-sizing:border-box; }
    .ltsr-stack { display:flex; flex-direction:column; gap:1rem; }
    .ltsr-muted { color:var(--ltsr-muted); }
    .ltsr-strong { color:var(--ltsr-strong); font-weight:600; }
    .ltsr-num { font-variant-numeric:tabular-nums; }

    .ltsr-hero { display:flex; flex-wrap:wrap; align-items:flex-start; justify-content:space-between; gap:.75rem 1.5rem; padding:1.25rem 1.5rem; border:1px solid var(--ltsr-border); border-radius:.875rem; background:linear-gradient(135deg,var(--ltsr-soft),var(--ltsr-surface)); }
    .ltsr-eyebrow { margin:0; font-size:.7rem; font-weight:600; letter-spacing:.06em; text-transform:uppercase; color:var(--ltsr-muted); }
    .ltsr-hero-title { margin:.2rem 0 0; font-size:1.25rem; font-weight:700; line-height:1.25; color:var(--ltsr-strong); }
    .ltsr-hero-sub { margin:.2rem 0 0; color:var(--ltsr-muted); }

    .ltsr-badge { display:inline-flex; align-items:center; gap:.35rem; padding:.2rem .7rem; border-radius:999px; font-size:.75rem; font-weight:600; white-space:nowrap; border:1px solid transparent; }
    .ltsr-badge--ok { background:#ecfdf5; color:#047857; border-color:#a7f3d0; }
    .ltsr-badge--warn { background:#fffbeb; color:#b45309; border-color:#fde68a; }
    .ltsr-badge--bad { background:#fff1f2; color:#be123c; border-color:#fecdd3; }
    .ltsr-badge--info { background:#eff6ff; color:#1d4ed8; border-color:#bfdbfe; }
    .ltsr-badge--muted { background:#f1f5f9; color:#475569; border-color:#e2e8f0; }
    .dark .ltsr-badge--ok { background:rgba(16,185,129,.12); color:#6ee7b7; border-color:rgba(16,185,129,.3); }
    .dark .ltsr-badge--warn { background:rgba(245,158,11,.12); color:#fcd34d; border-color:rgba(245,158,11,.3); }
    .dark .ltsr-badge--bad { background:rgba(244,63,94,.12); color:#fda4af; border-color:rgba(244,63,94,.3); }
    .dark .ltsr-badge--info { background:rgba(59,130,246,.12); color:#93c5fd; border-color:rgba(59,130,246,.3); }
    .dark .ltsr-badge--muted { background:rgba(100,116,139,.15); color:#cbd5e1; border-color:rgba(100,116,139,.3); }

    .ltsr-banner { display:flex; gap:.75rem; align-items:flex-start; padding:.85rem 1.1rem; border-radius:.75rem; border:1px solid; }
    .ltsr-banner strong { display:block; font-weight:700; }
    .ltsr-banner--ok { background:#ecfdf5; border-color:#a7f3d0; color:#065f46; }
    .ltsr-banner--warn { background:#fffbeb; border-color:#fde68a; color:#92400e; }
    .dark .ltsr-banner--ok { background:rgba(16,185,129,.1); border-color:rgba(16,185,129,.3); color:#a7f3d0; }
    .dark .ltsr-banner--warn { background:rgba(245,158,11,.1); border-color:rgba(245,158,11,.3); color:#fde68a; }
    .ltsr-banner svg { width:1.25rem; height:1.25rem; flex:none; margin-top:.1rem; }

    .ltsr-cols { display:grid; gap:1rem; grid-template-columns:minmax(0,1fr); }
    .ltsr-cols--split { grid-template-columns:minmax(0,1fr) minmax(0,1.7fr); }
    @media (max-width: 900px) { .ltsr-cols--split { grid-template-columns:minmax(0,1fr); } }

    .ltsr-panel { border:1px solid var(--ltsr-border); border-radius:.875rem; background:var(--ltsr-surface); padding:1.1rem 1.25rem 1.25rem; }
    .ltsr-panel-head { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.5rem; margin:0 0 .9rem; padding-bottom:.7rem; border-bottom:1px solid var(--ltsr-border); }
    .ltsr-panel-title { margin:0; font-size:.9rem; font-weight:700; color:var(--ltsr-strong); }
    .ltsr-code { padding:.15rem .55rem; border-radius:.375rem; background:var(--ltsr-soft); border:1px solid var(--ltsr-border); font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-size:.72rem; font-weight:600; }

    .ltsr-kv { display:grid; grid-template-columns:repeat(auto-fit,minmax(9.5rem,1fr)); gap:.9rem 1.25rem; margin:0; }
    .ltsr-kv--stack { grid-template-columns:minmax(0,1fr); }
    .ltsr-kv dt { margin:0; font-size:.72rem; font-weight:500; color:var(--ltsr-muted); }
    .ltsr-kv dd { margin:.15rem 0 0; font-weight:600; color:var(--ltsr-strong); overflow-wrap:anywhere; }
    .ltsr-kv--stack > div { display:flex; justify-content:space-between; gap:1rem; padding:.45rem 0; border-bottom:1px dashed var(--ltsr-border); }
    .ltsr-kv--stack > div:last-child { border-bottom:0; }
    .ltsr-kv--stack dd { margin:0; text-align:right; }

    .ltsr-note { margin-top:.9rem; padding:.7rem .85rem; border-radius:.6rem; background:var(--ltsr-soft); border:1px solid var(--ltsr-border); white-space:pre-line; }
    .ltsr-note--bad { background:#fff1f2; border-color:#fecdd3; color:#9f1239; }
    .dark .ltsr-note--bad { background:rgba(244,63,94,.1); border-color:rgba(244,63,94,.3); color:#fda4af; }
    .ltsr-note b { display:block; margin-bottom:.15rem; font-size:.72rem; letter-spacing:.03em; text-transform:uppercase; opacity:.85; }

    .ltsr-tiles { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:.75rem; margin:0; }
    @media (max-width: 640px) { .ltsr-tiles { grid-template-columns:minmax(0,1fr); } }
    .ltsr-tile { padding:.75rem .9rem; border-radius:.7rem; background:var(--ltsr-soft); border:1px solid var(--ltsr-border); }
    .ltsr-tile dt { margin:0; font-size:.72rem; color:var(--ltsr-muted); }
    .ltsr-tile dd { margin:.2rem 0 0; font-size:1.05rem; font-weight:700; color:var(--ltsr-strong); font-variant-numeric:tabular-nums; }
    .ltsr-tile--ok dd { color:#059669; } .ltsr-tile--warn dd { color:#d97706; }

    .ltsr-proof { display:grid; grid-template-columns:minmax(0,15rem) minmax(0,1fr); gap:1rem; align-items:start; margin-top:1rem; padding:1rem; border-radius:.75rem; border:1px solid var(--ltsr-border); background:var(--ltsr-soft); }
    .ltsr-proof--pending { background:#fffbeb; border-color:#fde68a; }
    .dark .ltsr-proof--pending { background:rgba(245,158,11,.08); border-color:rgba(245,158,11,.3); }
    .ltsr-proof--noimg { grid-template-columns:minmax(0,1fr); }
    @media (max-width: 640px) { .ltsr-proof { grid-template-columns:minmax(0,1fr); } }
    .ltsr-proof-img { display:block; overflow:hidden; border-radius:.6rem; border:1px solid var(--ltsr-border); background:var(--ltsr-surface); }
    .ltsr-proof-img img { display:block; width:100%; height:12rem; object-fit:contain; background:repeating-conic-gradient(#f1f5f9 0% 25%, #fff 0% 50%) 50% / 16px 16px; }
    .dark .ltsr-proof-img img { background:#0b1220; }
    .ltsr-proof-title { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.5rem; margin:0 0 .75rem; }
    .ltsr-link { color:#2563eb; font-weight:600; text-decoration:underline; text-underline-offset:3px; font-size:.78rem; }
    .dark .ltsr-link { color:#93c5fd; }

    .ltsr-summary { display:flex; flex-wrap:wrap; align-items:center; gap:.5rem .6rem; }
    .ltsr-list { max-height:56vh; overflow:auto; border:1px solid var(--ltsr-border); border-radius:.875rem; background:var(--ltsr-surface); }
    .ltsr-row { display:grid; grid-template-columns:minmax(11rem,1.5fr) minmax(8rem,.8fr) minmax(14rem,1.7fr) 4.5rem minmax(11rem,1.3fr); gap:1rem; align-items:start; padding:.9rem 1.1rem; border-top:1px solid var(--ltsr-border); }
    .ltsr-row:first-child { border-top:0; }
    .ltsr-row--head { position:sticky; top:0; z-index:1; background:var(--ltsr-soft); backdrop-filter:blur(6px); font-size:.7rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:var(--ltsr-muted); align-items:center; padding-top:.65rem; padding-bottom:.65rem; }
    .ltsr-row.is-skipped { background:var(--ltsr-soft); }
    .ltsr-row.is-skipped .ltsr-name { color:var(--ltsr-muted); }
    .ltsr-name { margin:0; font-weight:700; color:var(--ltsr-strong); }
    .ltsr-sub { margin:.15rem 0 0; font-size:.75rem; color:var(--ltsr-muted); }
    .ltsr-thumb-wrap { display:flex; gap:.75rem; align-items:flex-start; }
    .ltsr-thumb { flex:none; width:3.5rem; height:3.5rem; overflow:hidden; border-radius:.5rem; border:1px solid var(--ltsr-border); background:var(--ltsr-surface); }
    .ltsr-thumb img { display:block; width:100%; height:100%; object-fit:cover; }
    .ltsr-thumb-meta { min-width:0; font-size:.75rem; line-height:1.4; }
    .ltsr-thumb-meta .ltsr-strong { display:block; }
    .ltsr-verdict-note { margin:.4rem 0 0; font-size:.75rem; color:var(--ltsr-muted); }
    .ltsr-row-label { display:none; }
    @media (max-width: 900px) {
        .ltsr-row { grid-template-columns:minmax(0,1fr); gap:.5rem; }
        .ltsr-row--head { display:none; }
        .ltsr-row-label { display:block; font-size:.68rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase; color:var(--ltsr-muted); }
    }
</style>
