{{-- Who a post is for when it is not for everybody. Takes $squadNames. --}}
@if(!empty($squadNames))
    <span class="mc-for-squads" title="{{ trans('hr-manager::board.squads_only') }}">
        @foreach($squadNames as $squad)
            <span class="mc-for-squad"><i class="fas fa-users" aria-hidden="true"></i> {{ $squad }}</span>
        @endforeach
        <span class="sr-only">{{ trans('hr-manager::board.squads_only') }}</span>
    </span>
@endif
