{{-- Mining at the corporation's moons. Expects $moons
     (CrossPluginDataService::getMoonMining), null when there is nothing to
     show. Apart from the mining panel above it: another window, and counted by
     Mining Manager over every refinery it follows. --}}
@if(!empty($moons))
    @php
        $moonValue = (float) $moons['value'];
        $moonIsk = match (true) {
            $moonValue >= 1e9 => number_format($moonValue / 1e9, 2) . ' B',
            $moonValue >= 1e6 => number_format($moonValue / 1e6, 1) . ' M',
            $moonValue >= 1e3 => number_format($moonValue / 1e3, 1) . ' k',
            default           => number_format($moonValue),
        };
        $moonStats = array_filter([
            ['moons', number_format($moons['moons']), true],
            ['days', number_format($moons['days']), true],
            // Mining Manager only knows the chunks it saw being pulled.
            ['chunks', number_format($moons['chunks']), $moons['chunks'] > 0],
            ['value', $moonIsk, $moonValue > 0],
        ], fn ($stat) => $stat[2]);
    @endphp
    <div class="card card-dark mb-3" style="border-left: 4px solid #a78bfa;">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-moon" style="color: #c4b5fd;"></i> {{ trans('hr-manager::players.moon_heading') }}</h3>
            <div class="card-tools"><small style="color: var(--hr-text-muted);">{{ trans('hr-manager::players.moon_window', ['n' => $moons['window']]) }}</small></div>
        </div>
        <div class="card-body">
            <div style="display:flex; flex-wrap:wrap; gap:10px;">
                @foreach($moonStats as [$moonKey, $moonFigure])
                    <div style="flex:1 1 130px; min-width:110px; background:rgba(255,255,255,0.03); border:1px solid var(--hr-border, #2c3138); border-radius:6px; padding:10px 12px; text-align:center;">
                        <div style="font-size:1.25rem; font-weight:700; color:#c4b5fd;">{{ $moonFigure }}</div>
                        <div style="font-size:0.7rem; color:var(--hr-text-muted); text-transform:uppercase; letter-spacing:0.4px; margin-top:3px;">{{ trans('hr-manager::players.moon_' . $moonKey) }}</div>
                    </div>
                @endforeach
            </div>
            <small class="d-block mt-2" style="color: var(--hr-text-muted);">
                @if($moons['last'])
                    {{ trans('hr-manager::players.moon_last', ['date' => $moons['last']]) }}
                @endif
                {{ trans('hr-manager::players.moon_note') }}
            </small>
        </div>
    </div>
@endif
