{{-- Layout for My Corp and the survey pages only: the tiles, the month bars
     and the time line. Colours come from the plugin's own variables. --}}
<style>
    .hr-manager-wrapper .mc-corp-logo { width: 32px; height: 32px; border-radius: 4px; margin-right: 8px; vertical-align: middle; }
    .hr-manager-wrapper .mc-since { color: var(--hr-text-light) !important; font-size: 0.95rem; }
    .hr-manager-wrapper .mc-since i { color: #667eea; margin-right: 4px; }
    .hr-manager-wrapper .mc-survey-row { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; padding: 12px 20px; border-bottom: 1px solid var(--hr-border); }
    .hr-manager-wrapper .mc-survey-row:last-child { border-bottom: none; }
    .hr-manager-wrapper .mc-tile-note { font-size: 0.75rem; color: var(--hr-text-muted) !important; margin-top: 2px; }
    .hr-manager-wrapper .mc-highlights { list-style: none; padding: 0; margin: 0; }
    .hr-manager-wrapper .mc-highlights li { display: flex; gap: 10px; padding: 6px 0; border-bottom: 1px dashed var(--hr-border); }
    .hr-manager-wrapper .mc-highlights li:last-child { border-bottom: none; }
    .hr-manager-wrapper .mc-hl-label { flex: 0 0 42%; color: var(--hr-text-muted) !important; font-size: 0.85rem; }
    .hr-manager-wrapper .mc-hl-value { flex: 1; color: var(--hr-text-light) !important; }
    .hr-manager-wrapper .mc-type-icon { width: 20px; height: 20px; border-radius: 3px; vertical-align: text-bottom; }
    .hr-manager-wrapper .mc-chart-row { margin-bottom: 14px; }
    .hr-manager-wrapper .mc-chart-label { display: flex; justify-content: space-between; font-size: 0.8rem; color: var(--hr-text-muted) !important; margin-bottom: 4px; }
    .hr-manager-wrapper .mc-bars { display: flex; align-items: flex-end; gap: 3px; height: 70px; }
    .hr-manager-wrapper .mc-bar { flex: 1; height: 100%; display: flex; align-items: flex-end; }
    .hr-manager-wrapper .mc-bar span { display: block; width: 100%; background: rgba(102, 126, 234, 0.45); border-radius: 2px 2px 0 0; min-height: 0; }
    .hr-manager-wrapper .mc-bar.best span { background: linear-gradient(180deg, #667eea 0%, #764ba2 100%); }
    .hr-manager-wrapper .mc-bar.loss span { background: rgba(220, 53, 69, 0.55); }
    .hr-manager-wrapper .mc-months { display: flex; gap: 3px; font-size: 0.65rem; color: var(--hr-text-muted) !important; }
    .hr-manager-wrapper .mc-months span { flex: 1; text-align: center; overflow: hidden; white-space: nowrap; }
    .hr-manager-wrapper .mc-timeline { list-style: none; padding: 0 0 0 18px; margin: 0; border-left: 2px solid var(--hr-border); }
    .hr-manager-wrapper .mc-timeline li { position: relative; padding: 0 0 12px 12px; }
    .hr-manager-wrapper .mc-timeline li::before { content: ''; position: absolute; left: -26px; top: 5px; width: 12px; height: 12px; border-radius: 50%; background: #667eea; border: 2px solid var(--hr-dark-bg); }
    .hr-manager-wrapper .mc-timeline li.left::before { background: #6c757d; }
    .hr-manager-wrapper .mc-timeline li.mark::before { background: #ffc107; }
    .hr-manager-wrapper .mc-timeline .mc-tl-date { font-size: 0.75rem; color: var(--hr-text-muted) !important; display: block; }
    .hr-manager-wrapper .mc-question { padding: 14px 0; border-bottom: 1px solid var(--hr-border); }
    .hr-manager-wrapper .mc-question:last-child { border-bottom: none; }
    .hr-manager-wrapper .mc-question .mc-prompt { font-weight: 600; color: var(--hr-text-white) !important; margin-bottom: 4px; display: block; }
    .hr-manager-wrapper .mc-question .mc-help { font-size: 0.85rem; color: var(--hr-text-muted) !important; margin-bottom: 8px; }
    .hr-manager-wrapper .mc-section { padding: 18px 0 4px; }
    .hr-manager-wrapper .mc-section h5 { color: var(--hr-text-white) !important; font-weight: 600; margin-bottom: 2px; }
    .hr-manager-wrapper .mc-choices { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 4px 16px; }
    .hr-manager-wrapper .mc-rating { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
    .hr-manager-wrapper .mc-error { color: #ff6b7a !important; font-size: 0.85rem; margin-top: 4px; }
    .hr-manager-wrapper .mc-result-bar { height: 8px; background: rgba(255, 255, 255, 0.06); border-radius: 4px; overflow: hidden; }
    .hr-manager-wrapper .mc-result-bar span { display: block; height: 100%; background: linear-gradient(90deg, #667eea 0%, #764ba2 100%); }
    .hr-manager-wrapper .mc-result-line { display: grid; grid-template-columns: minmax(140px, 40%) 1fr 90px; gap: 10px; align-items: center; padding: 3px 0; font-size: 0.9rem; }
    .hr-manager-wrapper .mc-text-answer { background: var(--hr-dark-card); border: 1px solid var(--hr-border); border-radius: 5px; padding: 8px 12px; margin-bottom: 6px; white-space: pre-wrap; color: var(--hr-text-light) !important; }
</style>
