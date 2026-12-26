{{-- Expects $listType and $tabs from WatchlistController: a count per list the
     viewer may open, or null for a tab without one. --}}
<div class="card card-dark mb-3">
    <div class="card-body py-2">
        <div class="d-flex flex-wrap gap-2">
            @foreach($tabs as $key => $count)
                @php
                    [$tabIcon, $tabBadge, $tabLabel] = [
                        'blacklist' => ['fa-ban', 'badge-rejected', trans('hr-manager::watchlist.blacklist')],
                        'whitelist' => ['fa-check-circle', 'badge-accepted', trans('hr-manager::watchlist.whitelist')],
                        'cleared'   => ['fa-history', '', trans('hr-manager::watchlist.tab_cleared')],
                        'proposals' => ['fa-hand-paper', 'badge-applied', trans('hr-manager::proposals.tab')],
                    ][$key];
                @endphp
                <a href="{{ route('hr-manager.watchlist.index', ['list_type' => $key]) }}"
                   class="btn btn-sm {{ $listType === $key ? 'btn-hr-primary' : 'btn-hr-secondary' }}">
                    @if($count !== null)<span class="badge badge-hr {{ $tabBadge }} mr-1">{{ $count }}</span>@endif
                    <i class="fas {{ $tabIcon }}"></i> {{ $tabLabel }}
                </a>
            @endforeach
        </div>
    </div>
</div>
