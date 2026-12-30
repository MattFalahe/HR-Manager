{{-- Layout for My Corp and the survey pages only: the header, tiles, panels,
     month bars and time line. Colours come from the plugin's own variables. --}}
<style>
    /* Bootstrap's own muted grey is too dark to read on these cards. */
    .hr-manager-wrapper.my-corp .text-muted { color: #a9b0bb !important; }
    /* So is its link blue. */
    .hr-manager-wrapper.my-corp .mc-panel a:not(.btn), .hr-manager-wrapper.my-corp .table a:not(.btn), .hr-manager-wrapper.my-corp .card-body > p a:not(.btn) { color: #8fa3ff; }
    /* AdminLTE's clearfix counts as a third item in a flex header and pushes
       whatever belongs on the right into the middle. */
    .hr-manager-wrapper.my-corp .card-header.d-flex::after { display: none; }
    .hr-manager-wrapper .mc-hero .card-header { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; padding: 16px 20px; border-radius: inherit; }
    .hr-manager-wrapper .mc-hero .card-header::after { display: none; }
    .hr-manager-wrapper .mc-hero-logo { width: 64px; height: 64px; border-radius: 6px; background: rgba(0, 0, 0, 0.25); }
    .hr-manager-wrapper .mc-hero-text { flex: 1 1 220px; min-width: 0; }
    .hr-manager-wrapper .mc-hero-text h3 { font-size: 1.35rem; color: #fff !important; }
    .hr-manager-wrapper .mc-hero-text span { color: rgba(255, 255, 255, 0.88) !important; font-size: 0.92rem; }
    .hr-manager-wrapper .mc-hero-switch { flex: 0 1 260px; margin: 0; }
    .hr-manager-wrapper .mc-hero-switch select { width: 100%; }
    .hr-manager-wrapper .mc-head { display: flex; justify-content: space-between; align-items: center; gap: 8px 16px; flex-wrap: wrap; margin: 28px 0 12px; }
    .hr-manager-wrapper .mc-head:first-child { margin-top: 0; }
    .hr-manager-wrapper .mc-head h4 { font-size: 1.05rem; font-weight: 600; margin: 0; color: var(--hr-text-white) !important; }
    .hr-manager-wrapper .mc-head h4 i, .hr-manager-wrapper .mc-accent { color: #8fa3ff !important; margin-right: 6px; }
    .hr-manager-wrapper .mc-head a:not(.btn) { color: #8fa3ff; }
    .hr-manager-wrapper .mc-years { display: flex; flex-wrap: wrap; gap: 4px; }
    .hr-manager-wrapper .mc-call { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; padding: 12px 16px; margin-bottom: 12px; border: 1px solid rgba(102, 126, 234, 0.45); border-left-width: 4px; border-radius: 5px; background: rgba(102, 126, 234, 0.1); }
    .hr-manager-wrapper .mc-call.warn { border-color: rgba(255, 193, 7, 0.5); background: rgba(255, 193, 7, 0.07); }
    .hr-manager-wrapper .mc-call > i { font-size: 1.1rem; color: #8fa3ff; }
    .hr-manager-wrapper .mc-call.warn > i { color: #ffc107; }
    .hr-manager-wrapper .mc-call-text { flex: 1 1 200px; color: var(--hr-text-light) !important; }
    .hr-manager-wrapper .mc-call-text small { display: block; color: var(--hr-text-muted) !important; }
    .hr-manager-wrapper .mc-panel { background: var(--hr-dark-card); border: 1px solid var(--hr-border); border-radius: 5px; padding: 14px 16px; }
    .hr-manager-wrapper .mc-panel h5 { font-size: 0.95rem; font-weight: 600; margin: 0 0 8px; color: var(--hr-text-white) !important; }
    .hr-manager-wrapper .mc-panels, .hr-manager-wrapper .mc-charts { display: flex; flex-wrap: wrap; gap: 15px; }
    .hr-manager-wrapper .mc-panels { margin-top: 15px; }
    /* Two to a row, and an odd one out takes the whole row. */
    .hr-manager-wrapper .mc-panels > .mc-panel, .hr-manager-wrapper .mc-charts > .mc-panel { flex: 1 1 calc(50% - 8px); min-width: min(100%, 320px); }
    .hr-manager-wrapper .mc-from-hr { border-left: 4px solid #667eea; }
    .hr-manager-wrapper .mc-from-hr h5 i { color: #8fa3ff; margin-right: 4px; }
    .hr-manager-wrapper .mc-message > :last-child { margin-bottom: 0; }
    .hr-manager-wrapper .mc-message > :first-child { margin-top: 0; }
    /* Headings smaller than the page's own, whatever somebody picks. */
    .hr-manager-wrapper .mc-message h1, .hr-manager-wrapper .mc-message h2, .hr-manager-wrapper .mc-message h3 { margin: 16px 0 6px; font-weight: 600; line-height: 1.3; color: var(--hr-text-white) !important; }
    .hr-manager-wrapper .mc-message h1 { font-size: 1.35rem; }
    .hr-manager-wrapper .mc-message h2 { font-size: 1.2rem; }
    .hr-manager-wrapper .mc-message h3 { font-size: 1.05rem; }
    /* AdminLTE puts quotes on white. */
    .hr-manager-wrapper .mc-message blockquote { margin: 0 0 1rem; padding: 6px 14px; border-left: 3px solid #667eea; background: rgba(102, 126, 234, 0.08); font-size: inherit; color: inherit; }
    .hr-manager-wrapper .mc-message blockquote > :last-child { margin-bottom: 0; }
    .hr-manager-wrapper .mc-message hr { border-color: var(--hr-border); }
    /* Whatever somebody pastes in stays inside the page, on a phone too. */
    .hr-manager-wrapper .mc-message { overflow-wrap: anywhere; }
    .hr-manager-wrapper .mc-message img { max-width: 100%; height: auto; }
    .hr-manager-wrapper .mc-message pre { overflow-x: auto; color: inherit; }
    .hr-manager-wrapper .mc-message table { display: block; margin-bottom: 1rem; overflow-x: auto; overflow-wrap: normal; }
    .hr-manager-wrapper .mc-message td, .hr-manager-wrapper .mc-message th { padding: 4px 10px; border: 1px solid var(--hr-border); }
    .hr-manager-wrapper .mc-from-hr + .mc-from-hr { margin-top: 12px; }
    .hr-manager-wrapper .mc-post small { color: var(--hr-text-muted) !important; }
    .hr-manager-wrapper .mc-post { margin-bottom: 12px; }
    .hr-manager-wrapper .mc-post.new { border-left: 4px solid #667eea; }
    .hr-manager-wrapper .mc-post h5 { font-size: 1.05rem; margin-bottom: 2px; overflow-wrap: anywhere; }
    .hr-manager-wrapper .mc-post small { display: block; }
    .hr-manager-wrapper .mc-post .mc-message { margin-top: 10px; }
    .hr-manager-wrapper .mc-for-squads { display: flex; flex-wrap: wrap; gap: 6px; margin: 4px 0; }
    .hr-manager-wrapper .mc-for-squad { display: inline-flex; align-items: center; gap: 6px; max-width: 100%; padding: 2px 10px; border: 1px solid #667eea; border-radius: 12px; background: rgba(102, 126, 234, 0.18); color: #c3ccff; font-size: 0.78rem; font-weight: 600; overflow-wrap: anywhere; }
    .hr-manager-wrapper .mc-post small.mc-for-gone { color: #ffc107 !important; }
    .hr-manager-wrapper .mc-for-pick legend { font-size: 1rem; font-weight: 700; margin-bottom: 0.5rem; }
    .hr-manager-wrapper .mc-for-list { display: flex; flex-wrap: wrap; gap: 4px 20px; max-height: 150px; overflow-y: auto; padding: 8px 12px; border: 1px solid var(--hr-border); border-radius: 4px; }
    .hr-manager-wrapper .mc-for-list label { margin: 0; font-weight: 400; }
    .hr-manager-wrapper .mc-post.over .mc-message { opacity: 0.6; }
    .hr-manager-wrapper .mc-post-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px 16px; flex-wrap: wrap; }
    .hr-manager-wrapper .mc-post-top > div:first-child { flex: 1 1 260px; min-width: 0; }
    .hr-manager-wrapper .mc-post-do { display: flex; align-items: center; gap: 6px; }
    .hr-manager-wrapper .mc-post summary { margin-top: 8px; color: #8fa3ff; font-size: 0.9rem; cursor: pointer; }
    .hr-manager-wrapper .mc-tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 170px), 1fr)); gap: 12px; }
    .hr-manager-wrapper .mc-tile { display: flex; gap: 12px; background: var(--hr-dark-card); border: 1px solid var(--hr-border); border-radius: 5px; padding: 14px; }
    .hr-manager-wrapper .mc-tile-icon { flex: 0 0 36px; height: 36px; border-radius: 8px; display: flex; align-items: center; justify-content: center; background: rgba(102, 126, 234, 0.16); }
    .hr-manager-wrapper .mc-tile-icon i { color: #8fa3ff; }
    .hr-manager-wrapper .mc-tile-label { font-size: 0.82rem; color: var(--hr-text-muted) !important; }
    .hr-manager-wrapper .mc-tile-value { font-size: 1.35rem; font-weight: 700; line-height: 1.25; color: var(--hr-text-white) !important; white-space: nowrap; }
    .hr-manager-wrapper .mc-ship { display: flex; align-items: center; gap: 12px; padding: 6px 0; }
    .hr-manager-wrapper .mc-ship img { width: 56px; height: 56px; border-radius: 6px; background: rgba(0, 0, 0, 0.3); }
    .hr-manager-wrapper .mc-ship strong, .hr-manager-wrapper .mc-ship small { display: block; }
    .hr-manager-wrapper .mc-ship strong { color: var(--hr-text-white) !important; }
    .hr-manager-wrapper .mc-chars { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 260px), 1fr)); gap: 12px; }
    .hr-manager-wrapper .mc-char { display: flex; gap: 12px; align-items: center; background: var(--hr-dark-card); border: 1px solid var(--hr-border); border-radius: 5px; padding: 12px; }
    .hr-manager-wrapper .mc-char.lost { border-color: rgba(220, 53, 69, 0.55); }
    .hr-manager-wrapper .mc-char.short { border-color: rgba(255, 193, 7, 0.5); }
    .hr-manager-wrapper .mc-char > div { min-width: 0; }
    .hr-manager-wrapper .mc-scopes summary { color: var(--hr-text-muted); font-size: 0.85rem; cursor: pointer; }
    .hr-manager-wrapper .mc-scopes code { display: block; padding: 0; background: none; color: var(--hr-text-light); font-size: 0.75rem; overflow-wrap: anywhere; }
    .hr-manager-wrapper .mc-char img { width: 64px; height: 64px; border-radius: 6px; }
    .hr-manager-wrapper .mc-char strong { color: var(--hr-text-white) !important; }
    .hr-manager-wrapper .mc-char-line { display: block; font-size: 0.85rem; color: var(--hr-text-light) !important; }
    .hr-manager-wrapper .mc-char-line i { width: 16px; text-align: center; color: var(--hr-text-muted); }
    .hr-manager-wrapper .mc-foot { margin-top: 28px; padding-top: 14px; border-top: 1px solid var(--hr-border); }
    .hr-manager-wrapper .mc-foot h5 { font-size: 0.85rem; font-weight: 600; margin: 0 0 6px; color: var(--hr-text-light) !important; }
    .hr-manager-wrapper .mc-foot p { font-size: 0.8rem; color: var(--hr-text-muted) !important; margin-bottom: 4px; }
    .hr-manager-wrapper .mc-survey-row { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 10px; }
    .hr-manager-wrapper .mc-tile-note { font-size: 0.75rem; color: var(--hr-text-muted) !important; margin-top: 2px; }
    .hr-manager-wrapper .mc-tile-place { display: inline-block; margin-top: 3px; padding: 1px 8px; border-radius: 10px; font-size: 0.75rem; font-weight: 600; background: rgba(102,126,234,0.22); color: #c3cdff !important; }
    .hr-manager-wrapper .mc-star { background: none; border: 0; padding: 0 6px; margin: 0; font-size: 1.1rem; line-height: 1; vertical-align: super; color: var(--hr-text-muted); cursor: default; }
    /* Ahead of the phone rule further down, which lets figures wrap. */
    .hr-manager-wrapper .mc-tile-value.mc-one-line { white-space: nowrap; }
    .hr-manager-wrapper #mc-star-says { font-variant-numeric: tabular-nums; }
    .hr-manager-wrapper .mc-highlights { list-style: none; padding: 0; margin: 0; }
    .hr-manager-wrapper .mc-highlights li { display: flex; gap: 10px; padding: 6px 0; border-bottom: 1px dashed var(--hr-border); }
    .hr-manager-wrapper .mc-highlights li:last-child { border-bottom: none; }
    .hr-manager-wrapper .mc-hl-label { flex: 0 0 42%; color: var(--hr-text-muted) !important; font-size: 0.85rem; }
    .hr-manager-wrapper .mc-hl-value { flex: 1; color: var(--hr-text-light) !important; }
    .hr-manager-wrapper .mc-type-icon { width: 20px; height: 20px; border-radius: 3px; vertical-align: text-bottom; }
    .hr-manager-wrapper .mc-chart-label { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; flex-wrap: wrap; font-size: 0.8rem; color: var(--hr-text-muted) !important; margin-bottom: 10px; }
    .hr-manager-wrapper .mc-chart-label h5 { margin: 0; }
    .hr-manager-wrapper .mc-bars { display: flex; align-items: flex-end; gap: 2px; height: 96px; border-bottom: 1px solid var(--hr-border); }
    .hr-manager-wrapper .mc-bar { position: relative; flex: 1; height: 100%; display: flex; align-items: flex-end; justify-content: center; }
    .hr-manager-wrapper .mc-bar span { display: block; width: 100%; max-width: 24px; background: rgba(102, 126, 234, 0.45); border-radius: 4px 4px 0 0; }
    .hr-manager-wrapper .mc-bar.best span { background: #8fa3ff; }
    .hr-manager-wrapper .mc-bar.loss span { background: rgba(220, 53, 69, 0.5); }
    .hr-manager-wrapper .mc-bar.loss.best span { background: #f0616d; }
    .hr-manager-wrapper .mc-bar:hover { background: rgba(255, 255, 255, 0.05); }
    .hr-manager-wrapper .mc-bar:hover::after { content: attr(data-tip); position: absolute; bottom: calc(100% + 4px); left: 50%; transform: translateX(-50%); z-index: 5; padding: 4px 8px; border-radius: 4px; background: #0f1115; border: 1px solid var(--hr-border); color: #fff; font-size: 0.75rem; white-space: nowrap; pointer-events: none; }
    .hr-manager-wrapper .mc-bar.near-start:hover::after { left: 0; transform: none; }
    .hr-manager-wrapper .mc-bar.near-end:hover::after { left: auto; right: 0; transform: none; }
    .hr-manager-wrapper .mc-months { display: flex; gap: 2px; margin-top: 4px; font-size: 0.68rem; color: var(--hr-text-muted) !important; }
    .hr-manager-wrapper .mc-months span { flex: 1 1 0; width: 0; display: flex; justify-content: center; white-space: nowrap; }
    /* Two years side by side: the one being looked at in the accent, the other in grey. */
    .hr-manager-wrapper .mc-bars.pairs, .hr-manager-wrapper .mc-months.pairs { gap: 6px; }
    .hr-manager-wrapper .mc-bars.pairs .mc-bar { gap: 2px; }
    .hr-manager-wrapper .mc-bars .mc-bar span.now { background: #8fa3ff; }
    .hr-manager-wrapper .mc-bars .mc-bar span.was { background: #737883; }
    .hr-manager-wrapper .mc-key { display: inline-block; width: 12px; height: 12px; border-radius: 3px; vertical-align: -1px; }
    .hr-manager-wrapper .mc-key.now { background: #8fa3ff; }
    .hr-manager-wrapper .mc-key.was { background: #737883; }
    .hr-manager-wrapper .mc-legend-line { display: flex; align-items: center; flex-wrap: wrap; gap: 6px 16px; color: var(--hr-text-light) !important; }
    .hr-manager-wrapper .mc-legend-line small { flex: 1 1 260px; color: var(--hr-text-muted) !important; }
    .hr-manager-wrapper .mc-against { margin-bottom: 10px; font-size: 0.9rem; color: var(--hr-text-light) !important; }
    .hr-manager-wrapper .mc-against strong { font-size: 1.15rem; color: var(--hr-text-white) !important; }
    .hr-manager-wrapper .mc-against small { display: block; color: var(--hr-text-muted) !important; }
    .hr-manager-wrapper .mc-change { margin-left: 6px; white-space: nowrap; }
    .hr-manager-wrapper .mc-chart-table { margin-top: 12px; }
    .hr-manager-wrapper .mc-chart-table summary { color: var(--hr-text-muted); font-size: 0.85rem; cursor: pointer; margin-bottom: 8px; }
    .hr-manager-wrapper .mc-by-character { margin-top: 15px; }
    .hr-manager-wrapper .mc-by-character summary { color: #8fa3ff; font-size: 0.9rem; font-weight: 600; cursor: pointer; margin-bottom: 8px; }
    .hr-manager-wrapper .mc-by-character td, .hr-manager-wrapper .mc-by-character th { white-space: nowrap; vertical-align: middle; }
    .hr-manager-wrapper .mc-by-character td.mc-who { min-width: 150px; }
    .hr-manager-wrapper .mc-by-character .mc-who img { width: 24px; height: 24px; border-radius: 4px; margin-right: 8px; }
    .hr-manager-wrapper .mc-by-character tfoot th { border-top: 2px solid var(--hr-border); color: var(--hr-text-white) !important; }
    .hr-manager-wrapper .mc-table-note { font-size: 0.8rem; color: #a9b0bb !important; margin: 6px 0 0; }
    .hr-manager-wrapper .mc-timeline { list-style: none; padding: 0; margin: 0 0 0 14px; border-left: 2px solid var(--hr-border); }
    .hr-manager-wrapper .mc-timeline li { position: relative; padding: 2px 0 16px 28px; color: var(--hr-text-light); }
    .hr-manager-wrapper .mc-timeline li:last-child { padding-bottom: 0; }
    .hr-manager-wrapper .mc-timeline .mc-tl-year { font-weight: 700; font-size: 0.95rem; color: var(--hr-text-white) !important; padding-bottom: 10px; }
    .hr-manager-wrapper .mc-tl-node { position: absolute; left: -15px; top: 2px; width: 28px; height: 28px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: #4b5fc4; border: 2px solid var(--hr-dark-bg); }
    .hr-manager-wrapper .mc-tl-node i { font-size: 0.7rem; color: #fff; }
    .hr-manager-wrapper .mc-timeline li.left .mc-tl-node { background: #5a6268; }
    .hr-manager-wrapper .mc-timeline li.landmark .mc-tl-node { background: #a87a00; }
    .hr-manager-wrapper .mc-timeline .mc-tl-date { font-size: 0.75rem; color: var(--hr-text-muted) !important; display: block; }
    .hr-manager-wrapper .mc-question { padding: 14px 0; border-bottom: 1px solid var(--hr-border); }
    .hr-manager-wrapper .mc-question:last-child { border-bottom: none; }
    .hr-manager-wrapper .mc-question .mc-prompt { font-weight: 600; color: var(--hr-text-white) !important; margin-bottom: 4px; display: block; }
    .hr-manager-wrapper .mc-question .mc-help { font-size: 0.85rem; color: var(--hr-text-muted) !important; margin-bottom: 8px; }
    .hr-manager-wrapper .mc-left { margin-bottom: 10px; }
    .hr-manager-wrapper .mc-left summary { cursor: pointer; }
    .hr-manager-wrapper .mc-section { padding: 18px 0 4px; }
    .hr-manager-wrapper .mc-section h5 { color: var(--hr-text-white) !important; font-weight: 600; margin-bottom: 2px; }
    .hr-manager-wrapper .mc-choices { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 240px), 1fr)); gap: 4px 16px; }
    .hr-manager-wrapper .mc-rating { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
    .hr-manager-wrapper .mc-error { color: #ff6b7a !important; font-size: 0.85rem; margin-top: 4px; }
    .hr-manager-wrapper .mc-result-bar { height: 8px; background: rgba(255, 255, 255, 0.06); border-radius: 4px; overflow: hidden; }
    .hr-manager-wrapper .mc-result-bar span { display: block; height: 100%; background: linear-gradient(90deg, #667eea 0%, #764ba2 100%); }
    .hr-manager-wrapper .mc-result-line { display: grid; grid-template-columns: minmax(140px, 40%) 1fr 90px; gap: 10px; align-items: center; padding: 3px 0; font-size: 0.9rem; }
    .hr-manager-wrapper .mc-result-line.mc-by-votes { grid-template-columns: minmax(110px, 36%) 1fr 160px; }
    .hr-manager-wrapper .mc-chars { align-items: start; }
    .hr-manager-wrapper .mc-alt-state { margin-top: 6px; font-size: 0.85rem; color: var(--hr-text-light) !important; }
    .hr-manager-wrapper .mc-chars .mc-char { align-items: flex-start; }
    /* SeAT themes tend to paint every submit button as the main one, which
       makes saying no look the same as saying yes. */
    .hr-manager-wrapper.my-corp button.mc-quiet { background: transparent !important; border: 1px solid var(--hr-border) !important; box-shadow: none !important; color: var(--hr-text-light) !important; }
    .hr-manager-wrapper.my-corp button.mc-quiet:hover, .hr-manager-wrapper.my-corp button.mc-quiet:focus { border-color: #8fa3ff !important; color: #fff !important; }
    .hr-manager-wrapper .mc-alt-ask summary { color: #8fa3ff; font-size: 0.85rem; }
    .hr-manager-wrapper .mc-alt-ask { margin-top: 6px; }
    .hr-manager-wrapper .mc-alt-ask summary { cursor: pointer; }
    .hr-manager-wrapper .mc-alt { align-items: flex-start; flex-wrap: wrap; margin-bottom: 10px; }
    .hr-manager-wrapper .mc-alt-who { flex: 1 1 260px; min-width: 0; }
    .hr-manager-wrapper .mc-alt-do { flex: 0 1 370px; }
    .hr-manager-wrapper .mc-alt a:not(.btn) { color: #8fa3ff; }
    .hr-manager-wrapper .mc-alt-warn { margin-top: 4px; font-size: 0.85rem; color: #ffc107 !important; }
    .hr-manager-wrapper .mc-squads { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr)); gap: 12px; }
    .hr-manager-wrapper .mc-squad { display: flex; flex-direction: column; }
    .hr-manager-wrapper .mc-squad form, .hr-manager-wrapper .mc-squad > .mc-squad-note:last-child { margin-top: auto; margin-bottom: 0; }
    .hr-manager-wrapper .mc-squad-top { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 10px; }
    .hr-manager-wrapper .mc-squad-top > div { flex: 1; min-width: 0; }
    .hr-manager-wrapper .mc-squad-top h5 { margin: 0; overflow-wrap: anywhere; }
    .hr-manager-wrapper .mc-squad-top a { font-size: 0.8rem; }
    .hr-manager-wrapper .mc-squad-top img { width: 48px; height: 48px; object-fit: cover; border-radius: 6px; }
    .hr-manager-wrapper .mc-squad p { color: var(--hr-text-light) !important; overflow-wrap: anywhere; }
    .hr-manager-wrapper .mc-squad .mc-squad-note { font-size: 0.85rem; color: #a9b0bb !important; margin-bottom: 8px; }
    .hr-manager-wrapper .mc-squad-picks { max-height: 420px; overflow-y: auto; }
    .hr-manager-wrapper .mc-squad-pick { display: flex; align-items: center; gap: 6px 14px; flex-wrap: wrap; padding: 6px 0; border-bottom: 1px dashed var(--hr-border); }
    .hr-manager-wrapper .mc-squad-pick label { flex: 0 1 240px; font-weight: 400; overflow-wrap: anywhere; color: var(--hr-text-light) !important; }
    .hr-manager-wrapper .mc-squad-pick input[type="text"] { flex: 1 1 240px; width: auto; }
    .hr-manager-wrapper .mc-from-hr summary { cursor: pointer; color: #a9b0bb; }
    .hr-manager-wrapper .mc-legend { font-size: 1rem; font-weight: 700; margin-bottom: 8px; color: var(--hr-text-light) !important; }
    .hr-manager-wrapper .mc-kind { display: flex; gap: 10px; padding: 10px 12px; margin-bottom: 8px; border: 1px solid var(--hr-border); border-radius: 5px; cursor: pointer; font-weight: 400; }
    .hr-manager-wrapper .mc-kind:hover { border-color: #667eea; }
    .hr-manager-wrapper .mc-kind input { margin-top: 4px; }
    .hr-manager-wrapper .mc-kind small { display: block; color: #a9b0bb !important; }
    .hr-manager-wrapper .mc-said { background: var(--hr-dark-card); border: 1px solid var(--hr-border); border-left: 4px solid var(--hr-border); border-radius: 5px; padding: 10px 14px; margin-bottom: 10px; }
    .hr-manager-wrapper .mc-said.hr { border-left-color: #667eea; }
    .hr-manager-wrapper .mc-said.note { border-left-color: #ffc107; background: rgba(255, 193, 7, 0.06); }
    .hr-manager-wrapper .mc-said-who { margin-bottom: 4px; }
    .hr-manager-wrapper .mc-said-who strong { color: var(--hr-text-white) !important; }
    .hr-manager-wrapper .mc-said-who small { color: #a9b0bb !important; margin-left: 6px; }
    .hr-manager-wrapper .mc-said-about { margin-bottom: 4px; }
    .hr-manager-wrapper .mc-said-text { white-space: pre-wrap; overflow-wrap: anywhere; color: var(--hr-text-light) !important; }
    .hr-manager-wrapper .mc-dates { display: flex; flex-wrap: wrap; gap: 0 16px; }
    .hr-manager-wrapper .mc-dates .form-group { flex: 1 1 180px; }
    /* The browser's own calendar sign is black, on a dark field. */
    .hr-manager-wrapper.my-corp input[type="date"] { color-scheme: dark; }
    .hr-manager-wrapper .mc-leave { margin-bottom: 10px; }
    .hr-manager-wrapper .mc-leave.now { border-left: 4px solid #e0a800; }
    .hr-manager-wrapper .mc-leave-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 6px 10px; flex-wrap: wrap; }
    .hr-manager-wrapper .mc-leave-top strong { color: var(--hr-text-white) !important; }
    .hr-manager-wrapper .mc-leave form { margin: 10px 0 0; }
    @media (max-width: 767.98px) {
        /* Icon over label, each tab as wide as its longest word, so they fit
           in one row without breaking a word. */
        .hr-manager-wrapper.my-corp .hr-corp-tabs .nav-tabs { flex-wrap: nowrap; padding: 0 2px; }
        .hr-manager-wrapper.my-corp .hr-corp-tabs .nav-tabs .nav-item { flex: 1 1 auto; min-width: min-content; }
        .hr-manager-wrapper.my-corp .hr-corp-tabs .nav-tabs .nav-link { position: relative; padding: 8px 2px; text-align: center; font-size: 0.7rem; overflow-wrap: normal; word-break: normal; }
        .hr-manager-wrapper.my-corp .hr-corp-tabs .nav-tabs .nav-link i { display: block; margin: 0 0 4px; font-size: 1rem; }
        .hr-manager-wrapper.my-corp .hr-corp-tabs .nav-tabs .nav-link .badge { position: absolute; top: 3px; left: calc(50% + 6px); }
        .hr-manager-wrapper .mc-tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
        .hr-manager-wrapper .mc-alt-do { flex-basis: 100%; }
        .hr-manager-wrapper .mc-tile { padding: 10px; gap: 8px; }
        .hr-manager-wrapper .mc-tile-icon { flex-basis: 26px; height: 26px; font-size: 0.8rem; }
        .hr-manager-wrapper .mc-tile-value { font-size: 1.1rem; white-space: normal; }
        .hr-manager-wrapper .mc-star { padding: 0 2px; }
    }
    @media (max-width: 479.98px) {
        /* A phone has no room for nine in a row, so they go five to a row. */
        .hr-manager-wrapper.my-corp .hr-corp-tabs .nav-tabs { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); }
        .hr-manager-wrapper .mc-highlights .mc-hl-value small { display: block; }
    }
    @media (max-width: 575.98px) {
        /* The bar under its text, or votes and people leave it no width. */
        .hr-manager-wrapper .mc-result-line.mc-by-votes { grid-template-columns: 1fr auto; gap: 2px 10px; padding: 6px 0; }
        .hr-manager-wrapper .mc-result-line.mc-by-votes .mc-result-bar { order: 3; grid-column: 1 / -1; }
    }
    .hr-manager-wrapper .mc-text-answer { background: var(--hr-dark-card); border: 1px solid var(--hr-border); border-radius: 5px; padding: 8px 12px; margin-bottom: 6px; color: var(--hr-text-light) !important; }
    /* Only what the member typed keeps its line breaks, not the markup around it. */
    .hr-manager-wrapper .mc-text-answer span { white-space: pre-wrap; }
    /* Has a background of its own, because the page behind it is light or dark depending on SeAT's skin. */
    .hr-manager-wrapper.my-corp .mc-footer { margin: 0 0 16px; padding: 8px 14px; text-align: center; font-size: 0.85rem; background: var(--hr-dark-card); border: 1px solid var(--hr-border); border-radius: 5px; color: #a9b0bb !important; }
    .hr-manager-wrapper.my-corp .mc-footer a { color: #8fa3ff; }
</style>
