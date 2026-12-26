{{-- Who decided the proposal in $p, and when. --}}
@if($p->handled_at)
    <span class="mc-char-line"><i class="fas {{ $p->status === 'approved' ? 'fa-check text-success' : 'fa-times text-danger' }}"></i>
        {{ trans('hr-manager::proposals.' . ($p->status === 'approved' ? 'approved_by' : 'declined_by'), ['name' => $names[$p->handled_by_character_id] ?? ('User #' . $p->handled_by_user_id), 'date' => $p->handled_at->format('j M Y H:i')]) }}
    </span>
@endif
