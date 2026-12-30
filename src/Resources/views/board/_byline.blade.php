{{-- Who wrote a post and when. Takes $post and $names. --}}
@php
    $writer = $names[$post->created_by_character_id] ?? null;
    $day = $post->created_at->format('j F Y');
    $changed = $post->edited_at?->format('j F Y H:i');
    // Only worth naming when it was somebody else.
    $editor = $post->edited_by_character_id !== $post->created_by_character_id ? ($names[$post->edited_by_character_id] ?? null) : null;
@endphp
{{ $writer ? trans('hr-manager::board.by', ['name' => $writer, 'date' => $day]) : trans('hr-manager::board.on', ['date' => $day]) }}
@if($changed)
    &middot; {{ $editor ? trans('hr-manager::board.edited_by', ['date' => $changed, 'name' => $editor]) : trans('hr-manager::board.edited', ['date' => $changed]) }}
@endif
