{{-- For the security figures on Corp Health and on a player page. Each kind keeps
     its colour whatever else is switched on or off. --}}
<style>
    .hr-manager-wrapper .sec-key_lost { --sec: #338ced; }
    .hr-manager-wrapper .sec-joined { --sec: #e76624; }
    .hr-manager-wrapper .sec-blacklist { --sec: #00a888; }
    .hr-manager-wrapper .sec-hostile_isk { --sec: #d28e05; }
    .hr-manager-wrapper .sec-ship { --sec: #e24d8b; }
    .hr-manager-wrapper .sec-odd_payment { --sec: #0aac23; }
    .hr-manager-wrapper .sec-outside_isk { --sec: #9887ef; }
    .hr-manager-wrapper .sec-no_account { --sec: #eb6263; }

    .hr-manager-wrapper .sec-dot { display: inline-block; flex: none; width: 10px; height: 10px; border-radius: 3px; background: var(--sec); }

    .hr-manager-wrapper .sec-kinds { display: flex; flex-wrap: wrap; gap: 6px; }
    .hr-manager-wrapper .sec-kind { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border: 1px solid var(--hr-border); border-radius: 14px; font-size: 0.8rem; color: var(--hr-text-light); background: rgba(255, 255, 255, 0.05); }
    .hr-manager-wrapper a.sec-kind:hover { color: var(--hr-text-white); border-color: #667eea; text-decoration: none; }
    .hr-manager-wrapper .sec-kind.off { color: var(--hr-text-muted); background: none; border-style: dashed; }
    .hr-manager-wrapper .sec-kind.off .sec-dot { background: none; border: 2px solid var(--sec); }

    .hr-manager-wrapper .sec-tiles { grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); }

    .hr-manager-wrapper .sec-bars { display: flex; align-items: flex-end; gap: 4px; height: 150px; padding-top: 18px; border-bottom: 1px solid var(--hr-border); }
    .hr-manager-wrapper .sec-bar { position: relative; flex: 1; min-width: 0; height: 100%; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; }
    .hr-manager-wrapper .sec-bar b { font-size: 0.75rem; font-weight: 600; line-height: 16px; color: var(--hr-text-light); }
    .hr-manager-wrapper .sec-stack { display: flex; flex-direction: column-reverse; gap: 2px; width: 100%; max-width: 28px; min-height: 3px; }
    .hr-manager-wrapper .sec-stack span { min-height: 3px; background: var(--sec); }
    .hr-manager-wrapper .sec-stack span:last-child { border-radius: 4px 4px 0 0; }
    .hr-manager-wrapper .sec-bar:hover { background: rgba(255, 255, 255, 0.05); }
    .hr-manager-wrapper .sec-bar:hover::after { content: attr(data-tip); position: absolute; bottom: 8px; left: 50%; transform: translateX(-50%); z-index: 5; padding: 6px 10px; border: 1px solid var(--hr-border); border-radius: 4px; background: #0f1115; color: var(--hr-text-light); font-size: 0.75rem; line-height: 1.5; white-space: pre; pointer-events: none; }
    .hr-manager-wrapper .sec-bar.near-start:hover::after { left: 0; transform: none; }
    .hr-manager-wrapper .sec-bar.near-end:hover::after { left: auto; right: 0; transform: none; }
    .hr-manager-wrapper .sec-months { display: flex; gap: 4px; margin-top: 4px; }
    .hr-manager-wrapper .sec-months span { flex: 1; min-width: 0; text-align: center; white-space: nowrap; font-size: 0.7rem; line-height: 1.25; color: var(--hr-text-muted); }

    .hr-manager-wrapper .sec-issue { display: flex; align-items: flex-start; gap: 10px; padding: 8px 0; border-top: 1px solid var(--hr-border); }
    .hr-manager-wrapper .sec-issue:first-child { border-top: 0; padding-top: 0; }
    .hr-manager-wrapper .sec-issue .sec-dot { margin-top: 6px; }
    .hr-manager-wrapper .sec-issue > div { flex: 1; min-width: 0; overflow-wrap: anywhere; }
    .hr-manager-wrapper .sec-issue small { display: block; color: var(--hr-text-muted); }

    .hr-manager-wrapper .sec-figures summary { color: var(--hr-text-muted); font-size: 0.85rem; cursor: pointer; }
    .hr-manager-wrapper .sec-figures .table { margin-top: 8px; }
</style>
