{{-- What HR posted for this corporation, pinned posts first. --}}
<div class="mc-head">
    <h4><i class="fas fa-newspaper"></i> {{ trans('hr-manager::board.member_title') }}</h4>
</div>
@foreach($posts as $post)
    <article class="mc-panel mc-post {{ $postsNew->contains('id', $post->id) ? 'new' : '' }}" id="post-{{ $post->id }}">
        <h5>
            @if($post->pinned)
                <i class="fas fa-thumbtack mc-accent" title="{{ trans('hr-manager::board.pinned') }}"></i>
            @endif
            {{ $post->title }}
            @if($postsNew->contains('id', $post->id))
                <span class="badge badge-danger">{{ trans('hr-manager::board.new') }}</span>
            @endif
        </h5>
        @include('hr-manager::board._squads', ['squadNames' => $postSquads[$post->id] ?? []])
        <small>@include('hr-manager::board._byline')</small>
        <div class="mc-message">{!! $post->html() !!}</div>
    </article>
@endforeach
@if($posts->hasPages())
    {{ $posts->appends(['corp' => $corporationId, 'tab' => 'board'])->links() }}
@endif
