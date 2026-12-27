<style>
    .hr-manager-wrapper .hr-hint { color: var(--hr-text-muted) !important; }
    .hr-manager-wrapper [hidden] { display: none !important; }
    .hr-manager-wrapper .hr-proposal-open { margin-left: auto; }
    .hr-manager-wrapper .hr-pick { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr)); gap: 12px; }
    /* A theme's own margin on labels would leave the cards uneven. */
    .hr-manager-wrapper .hr-pick .mc-char { align-items: flex-start; margin: 0; font-weight: 400; }
    .hr-manager-wrapper .hr-pick label.mc-char { cursor: pointer; }
    .hr-manager-wrapper .hr-pick input { flex: 0 0 auto; width: 18px; height: 18px; margin-top: 3px; accent-color: #667eea; }
    .hr-manager-wrapper .hr-pick img { width: 48px; height: 48px; }
    .hr-manager-wrapper .hr-pick .mc-char > div { min-width: 0; overflow-wrap: anywhere; }
    .hr-manager-wrapper .hr-pick a { color: #8fa3ff; font-size: 0.85rem; }
</style>
