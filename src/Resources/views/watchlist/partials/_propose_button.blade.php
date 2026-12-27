{{-- The way to the proposal form, for recruiters who cannot add to the
     blacklist themselves. $about: the character it starts with, if any. --}}
@if(\HrManager\Services\BlacklistProposalService::mayPropose(auth()->user()) && app(\HrManager\Services\BlacklistProposalService::class)->available())
    <a href="{{ route('hr-manager.watchlist.index', array_filter(['list_type' => 'proposals', 'character' => $about ?? null])) }}" class="btn btn-sm btn-hr-secondary btn-icon {{ $wrap ?? '' }}">
        <i class="fas fa-hand-paper"></i> {{ trans('hr-manager::proposals.propose') }}
    </a>
@endif
