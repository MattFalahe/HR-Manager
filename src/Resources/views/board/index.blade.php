@extends('web::layouts.grids.12')

@section('title', trans("hr-manager::$page.title"))
@section('page_header', trans($page === 'board' ? 'hr-manager::menu.member_content' : 'hr-manager::menu.recruitment'))

@push('head')
@include('hr-manager::partials._stylesheet')
@include('hr-manager::my-corp.partials._styles')
@endpush

@section('full')
<div class="hr-manager-wrapper my-corp">
    @include('hr-manager::partials._page_tabs')
    <div class="page-intro-banner">
        <div class="page-intro-header">
            <div class="page-intro-body">
                <h4><i class="fas fa-newspaper"></i> {{ trans("hr-manager::$page.intro_label") }}</h4>
                <p>{{ trans("hr-manager::$page.intro_body") }}</p>
            </div>
        </div>
    </div>

    @if($corporationId === null)
        <div class="card card-dark">
            <div class="card-body"><p class="mb-0">{{ trans("hr-manager::$page.no_corp") }}</p></div>
        </div>
    @else
        @include('hr-manager::partials._corp_picker', ['pickerRoute' => "hr-manager.$page.index", 'pickerMore' => []])

        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-pen"></i> {{ trans("hr-manager::$page.new_title") }}</h3>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route("hr-manager.$page.store") }}">
                    @csrf
                    <input type="hidden" name="corporation_id" value="{{ $corporationId }}">
                    @include('hr-manager::board._form', ['post' => null])
                    <button type="submit" class="btn btn-hr-primary"><i class="fas fa-paper-plane"></i> {{ trans("hr-manager::$page.publish") }}</button>
                </form>
            </div>
        </div>

        <div class="card card-dark">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-newspaper"></i> {{ trans("hr-manager::$page.list_title") }}</h3>
            </div>
            <div class="card-body">
                @if($posts->isEmpty())
                    <p class="mb-0">{{ trans("hr-manager::$page.none") }}</p>
                @endif
                @foreach($posts as $post)
                    <div class="mc-panel mc-post {{ $post->isOver() ? 'over' : '' }}">
                        <div class="mc-post-top">
                            <div>
                                <h5>
                                    @if($post->pinned)
                                        <i class="fas fa-thumbtack mc-accent" title="{{ trans("hr-manager::$page.pinned") }}"></i>
                                    @endif
                                    {{ $post->title }}
                                    @if($post->isOver())
                                        <span class="badge badge-secondary">{{ trans("hr-manager::$page.over") }}</span>
                                    @elseif($post->featured)
                                        <span class="badge badge-info">{{ trans("hr-manager::$page.featured") }}</span>
                                    @endif
                                </h5>
                                @include('hr-manager::board._squads', ['squadNames' => $squadBadges[$post->id]['names'] ?? []])
                                @if($squadBadges[$post->id]['nobody'] ?? false)
                                    <small class="mc-for-gone"><i class="fas fa-exclamation-triangle"></i> {{ trans('hr-manager::board.squads_gone') }}</small>
                                @endif
                                <small>@include('hr-manager::board._byline')</small>
                                @if($post->shows_until)
                                    <small><i class="fas fa-hourglass-half"></i> {{ trans("hr-manager::$page." . ($post->isOver() ? 'showed_until' : 'shows_until'), ['date' => $post->shows_until->format('j F Y')]) }}</small>
                                @endif
                            </div>
                            <div class="mc-post-do">
                                <a href="{{ route("hr-manager.$page.edit", $post->id) }}" class="btn btn-sm btn-hr-secondary"><i class="fas fa-pen"></i> {{ trans("hr-manager::$page.edit") }}</a>
                                <form method="POST" action="{{ route("hr-manager.$page.destroy", $post->id) }}" onsubmit="return confirm(@js(trans("hr-manager::$page.delete_confirm", ['title' => $post->title])));">
                                    @csrf
                                    <button type="submit" class="btn btn-sm mc-quiet"><i class="fas fa-trash"></i> {{ trans("hr-manager::$page.delete") }}</button>
                                </form>
                            </div>
                        </div>
                        <details>
                            <summary>{{ trans("hr-manager::$page.show_text") }}</summary>
                            <div class="mc-message">{!! $post->html() !!}</div>
                        </details>
                    </div>
                @endforeach
            </div>
            @if($posts->hasPages())
                <div class="card-footer">{{ $posts->appends(['corporation_id' => $corporationId])->links() }}</div>
            @endif
        </div>
    @endif
</div>
@endsection
