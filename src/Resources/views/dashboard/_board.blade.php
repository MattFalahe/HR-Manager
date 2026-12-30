{{-- The recruiters' board. Takes $boardPosts, $boardNames, $boardCorporations and $mayWriteBoard. --}}
@push('head')
@include('hr-manager::my-corp.partials._styles')
@endpush
@php $shown = 3; @endphp
<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-chalkboard"></i> {{ trans('hr-manager::recruiter-board.dashboard_title') }}</h3>
        @if($mayWriteBoard)
            <div class="card-tools">
                <a href="{{ route('hr-manager.recruiter-board.index') }}" class="btn btn-sm btn-hr-secondary btn-icon"><i class="fas fa-pen"></i> {{ trans('hr-manager::recruiter-board.write') }}</a>
            </div>
        @endif
    </div>
    <div class="card-body">
        @foreach($boardPosts as $post)
            @if($loop->index === $shown)
                <details>
                    <summary>{{ trans_choice('hr-manager::recruiter-board.older', $loop->count - $shown, ['n' => $loop->count - $shown]) }}</summary>
            @endif
            <article class="mc-panel mc-post">
                <h5>
                    @if($post->pinned)
                        <i class="fas fa-thumbtack mc-accent" title="{{ trans('hr-manager::board.pinned') }}"></i>
                    @endif
                    {{ $post->title }}
                </h5>
                <small>
                    @include('hr-manager::board._byline', ['names' => $boardNames])
                    @if(count($boardCorporations) > 1)
                        &middot; {{ $boardCorporations[$post->corporation_id] ?? ('#' . $post->corporation_id) }}
                    @endif
                </small>
                <div class="mc-message">{!! $post->html() !!}</div>
            </article>
            @if($loop->last && $loop->index >= $shown)
                </details>
            @endif
        @endforeach
    </div>
</div>
