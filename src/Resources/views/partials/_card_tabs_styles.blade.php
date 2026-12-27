{{-- The tab bar shared by Corp Health and My Corp. Include inside @push('head'). --}}
<style>
    /* Tabbed pages use the canonical AdminLTE .card-tabs structure (matches
       CWM / Mining Manager). The .hr-corp-tabs hook class makes HR-specific
       style overrides easy to pinpoint. Base dark tab colours come from
       hr-manager.css (.hr-manager-wrapper .nav-tabs). Keep this block thin. */
    .hr-manager-wrapper .hr-corp-tabs > .card-header { background: transparent; border-bottom: none; }
    .hr-manager-wrapper .hr-corp-tabs .nav-tabs { padding: 0 6px; }
    .hr-manager-wrapper .hr-corp-tabs .nav-tabs .nav-link { padding: 10px 16px; color: var(--hr-text-muted, #9ca3af); border: 1px solid transparent; }
    .hr-manager-wrapper .hr-corp-tabs .nav-tabs .nav-link i { margin-right: 6px; }
    /* Inactive tabs lift slightly on hover so the row reads as clickable. */
    .hr-manager-wrapper .hr-corp-tabs .nav-tabs .nav-link:not(.active):hover {
        color: var(--hr-text-light, #e5e7eb) !important;
        background: rgba(255,255,255,0.04) !important;
        border-color: transparent !important;
    }
    /* Active tab: high-contrast so it's unmistakable which section you're on.
       Tinted indigo fill, bright text, and a solid accent top-bar. Overrides the
       AdminLTE / dark-theme default that rendered the active tab dimmer than the
       inactive ones. */
    .hr-manager-wrapper .hr-corp-tabs .nav-tabs .nav-link.active,
    .hr-manager-wrapper .hr-corp-tabs .nav-tabs .nav-item.show .nav-link {
        color: #ffffff !important;
        font-weight: 600;
        background: rgba(102,126,234,0.22) !important;
        border-color: transparent !important;
        border-top: 3px solid var(--hr-accent, #667eea) !important;
    }
    .hr-manager-wrapper .hr-corp-tabs .nav-tabs .nav-link.active i { color: #8fa3ff !important; }
</style>
