{{-- The two charts on the Dashboard. Leaving has the same colour in both. --}}
<style>
    .hr-manager-wrapper .flow-joined, .hr-manager-wrapper .flow-here { --flow: #338ced; }
    .hr-manager-wrapper .flow-left { --flow: #e76624; }
    .hr-manager-wrapper .flow-waiting { --flow: #8b93a1; }

    .hr-manager-wrapper .flow-top { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px 20px; margin-bottom: 12px; }
    .hr-manager-wrapper .flow-sums { display: flex; flex-wrap: wrap; gap: 6px 24px; }
    .hr-manager-wrapper .flow-sum strong { display: block; font-size: 1.4rem; line-height: 1.2; color: var(--hr-text-white); }
    .hr-manager-wrapper .flow-sum span { font-size: 0.8rem; color: var(--hr-text-muted); }
    .hr-manager-wrapper .flow-sum i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; background: var(--flow); }
    .hr-manager-wrapper .flow-note { font-size: 0.8rem; color: var(--hr-text-muted); margin: 8px 0 0; }

    .hr-manager-wrapper .flow-bars { display: flex; gap: 4px; }
    .hr-manager-wrapper .flow-bar { position: relative; flex: 1; min-width: 0; }
    .hr-manager-wrapper .flow-bar b { font-size: 0.75rem; font-weight: 600; line-height: 16px; color: var(--hr-text-light); }
    .hr-manager-wrapper .flow-half { height: 84px; display: flex; flex-direction: column; align-items: center; }
    .hr-manager-wrapper .flow-half.up { justify-content: flex-end; border-bottom: 1px solid var(--hr-border); padding-bottom: 1px; }
    .hr-manager-wrapper .flow-half.down { padding-top: 1px; }
    .hr-manager-wrapper .flow-half.tall { height: 168px; }
    .hr-manager-wrapper .flow-half span { width: 100%; max-width: 28px; min-height: 3px; background: var(--flow); }
    .hr-manager-wrapper .flow-half.up > span:first-of-type { border-radius: 4px 4px 0 0; }
    .hr-manager-wrapper .flow-half.up > span + span { margin-top: 2px; }
    .hr-manager-wrapper .flow-half.down > span { border-radius: 0 0 4px 4px; }
    .hr-manager-wrapper .flow-bar:hover { background: rgba(255, 255, 255, 0.05); }
    .hr-manager-wrapper .flow-bar:hover::after { content: attr(data-tip); position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); z-index: 5; padding: 6px 10px; border: 1px solid var(--hr-border); border-radius: 4px; background: #0f1115; color: var(--hr-text-light); font-size: 0.75rem; line-height: 1.5; white-space: pre; pointer-events: none; }
    .hr-manager-wrapper .flow-bar.near-start:hover::after { left: 0; transform: translateY(-50%); }
    .hr-manager-wrapper .flow-bar.near-end:hover::after { left: auto; right: 0; transform: translateY(-50%); }
    .hr-manager-wrapper .flow-months { display: flex; gap: 4px; margin-top: 4px; }
    .hr-manager-wrapper .flow-months span { flex: 1; min-width: 0; text-align: center; white-space: nowrap; font-size: 0.7rem; line-height: 1.25; color: var(--hr-text-muted); }

    .hr-manager-wrapper .flow-figures summary { color: var(--hr-text-muted); font-size: 0.85rem; cursor: pointer; }
    .hr-manager-wrapper .flow-figures .table { margin-top: 8px; }
    .hr-manager-wrapper .flow-corp { max-width: 220px; }
</style>
