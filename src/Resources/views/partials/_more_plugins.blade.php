{{-- Which plugins are missing for this page and what each would add to it, for
     the people who can do something about it. Expects $page, a key of
     PluginStatus::PAGES. Closed by default, and gone when nothing is missing. --}}
@canany(['hr-manager.director', 'hr-manager.admin'])
    @php
        $morePlugins = \HrManager\Services\Ecosystem\PluginStatus::forPage($page);
        $adds = fn (string $feature) => trans("hr-manager::plugins.adds.{$page}.{$feature}");
    @endphp
    @if($morePlugins)
        @push('head')
        <style>
            .hr-more-plugins { border: 1px solid var(--hr-border, #2c3138); border-left: 4px solid #667eea; border-radius: 6px; background: rgba(255,255,255,0.03); }
            .hr-more-plugins > summary { cursor: pointer; padding: 10px 14px; color: var(--hr-text-light, #d1d5db); }
            .hr-more-plugins > summary .fa-puzzle-piece { color: #818cf8; margin: 0 4px; }
            .hr-more-body { padding: 0 14px 12px; }
            .hr-more-line { color: var(--hr-text-muted, #9ca3af); font-size: 0.85rem; margin-bottom: 6px; }
            .hr-more-row { border-top: 1px solid var(--hr-border, #2c3138); padding: 10px 0; }
            .hr-more-head { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; margin-bottom: 4px; }
            .hr-more-head strong { color: var(--hr-text-white, #fff); }
            .hr-more-head a { font-size: 0.8rem; margin-left: auto; }
            .hr-more-head .badge { white-space: normal; text-align: left; }
            .hr-more-row ul { margin: 0; padding-left: 20px; font-size: 0.88rem; color: var(--hr-text-light, #d1d5db); }
            .hr-more-hub { color: var(--hr-text-muted, #9ca3af); font-size: 0.78rem; white-space: nowrap; }
            .hr-more-hub::before { content: '+ '; }
        </style>
        @endpush
        <details class="hr-more-plugins mt-3 mb-3">
            <summary>
                <i class="fas fa-puzzle-piece"></i>
                {{ trans('hr-manager::plugins.heading', ['plugins' => implode(', ', array_column($morePlugins, 'name'))]) }}
            </summary>
            <div id="hr-more-plugins" class="hr-more-body">
                <p class="hr-more-line">{{ trans('hr-manager::plugins.intro') }}</p>
                @foreach($morePlugins as $plugin)
                    <div class="hr-more-row">
                        <div class="hr-more-head">
                            <strong>{{ $plugin['name'] }}</strong>
                            @if($plugin['update'])
                                <span class="badge badge-warning">{{ trans('hr-manager::plugins.update', ['version' => $plugin['update']]) }}</span>
                            @endif
                            <a href="{{ $plugin['url'] }}" target="_blank" rel="noopener"><i class="fab fa-github"></i> {{ trans('hr-manager::plugins.docs') }}</a>
                        </div>
                        @if($plugin['hub'])
                            <p class="hr-more-line">{{ trans('hr-manager::plugins.hub_what') }}
                                @if($plugin['adds'])
                                    {{ trans('hr-manager::plugins.hub_only') }}
                                @endif
                            </p>
                        @endif
                        @if($plugin['adds'])
                            <ul>
                                @foreach($plugin['adds'] as $feature => $needsHub)
                                    <li>{{ $adds($feature) }}
                                        @if($needsHub)
                                            <span class="hr-more-hub">{{ trans('hr-manager::plugins.with_hub') }}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endforeach
                <a href="{{ route('hr-manager.help') }}#plugins"><i class="fas fa-book"></i> {{ trans('hr-manager::plugins.all') }}</a>
            </div>
        </details>
        @push('javascript')
        <script>
        // A link to the box from further up has to open it first.
        $(document).on('click', 'a[href="#hr-more-plugins"]', function () {
            $('.hr-more-plugins').prop('open', true);
        });
        </script>
        @endpush
    @endif
@endcanany
