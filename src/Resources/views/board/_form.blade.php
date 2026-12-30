{{-- What a post consists of. Takes $post, null for a new one, and $page for
     whose board it is. After a refused save it shows what was typed rather than
     what is stored. --}}
@php
    $typed = old('title') !== null || old('body') !== null;
    $shown = fn (string $field, ?string $stored) => is_string(old($field)) ? old($field) : $stored;
    $ticked = fn (string $field) => $typed ? (bool) old($field) : (bool) $post?->{$field};
@endphp
<div class="form-group">
    <label for="board-title">{{ trans("hr-manager::$page.field_title") }}</label>
    <input type="text" id="board-title" name="title" class="form-control" required maxlength="{{ \HrManager\Services\BoardService::MAX_TITLE }}" value="{{ $shown('title', $post?->title) }}">
</div>
<div class="form-group">
    <label for="board-body">{{ trans("hr-manager::$page.field_text") }}</label>
    @include('hr-manager::partials._markdown_editor', ['target' => 'board-body', 'preview' => route("hr-manager.$page.preview")])
    <textarea id="board-body" name="body" class="form-control hr-md-editor" rows="{{ $post ? 14 : 8 }}" required maxlength="{{ \HrManager\Services\BoardService::MAX_TEXT }}">{{ $shown('body', $post?->body) }}</textarea>
    <small class="form-text text-muted">{{ trans("hr-manager::$page.text_help") }}</small>
</div>
<div class="form-row">
    <div class="form-group col-md-6">
        <label for="board-until">{{ trans("hr-manager::$page.field_until") }}</label>
        <input type="date" id="board-until" name="shows_until" class="form-control" value="{{ $shown('shows_until', $post?->shows_until?->toDateString()) }}">
        <small class="form-text text-muted">{{ trans("hr-manager::$page.until_help") }}</small>
    </div>
    <div class="form-group col-md-6">
        <label class="mb-0"><input type="checkbox" name="pinned" value="1" {{ $ticked('pinned') ? 'checked' : '' }}> {{ trans("hr-manager::$page.field_pinned") }}</label>
        <small class="form-text text-muted mt-0 mb-2">{{ trans("hr-manager::$page.pinned_help") }}</small>
        @if($page === 'board')
            <label class="mb-0"><input type="checkbox" name="featured" value="1" {{ $ticked('featured') ? 'checked' : '' }}> {{ trans("hr-manager::$page.field_featured") }}</label>
        <small class="form-text text-muted mt-0 mb-2">{{ trans("hr-manager::$page.featured_help") }}</small>
        @endif
        @if(!$post)
            @if($discordHears)
                <label class="mb-0"><input type="checkbox" name="discord" value="1" {{ !$typed || old('discord') ? 'checked' : '' }}> {{ trans("hr-manager::$page.field_discord") }}</label>
                <small class="form-text text-muted mt-0">{{ trans("hr-manager::$page.discord_help") }}</small>
            @else
                <small class="form-text text-muted mt-0"><i class="fab fa-discord"></i> {{ trans("hr-manager::$page.discord_nobody") }}</small>
            @endif
        @endif
    </div>
</div>
