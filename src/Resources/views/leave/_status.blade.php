@php
    $badge = ['new' => 'badge-info', 'approved' => 'badge-success', 'running' => 'badge-warning', 'declined' => 'badge-danger', 'stopped' => 'badge-danger'][$leave->status] ?? 'badge-secondary';
@endphp
<span class="badge {{ $badge }}">{{ trans('hr-manager::leave.status_' . $leave->status) }}</span>
