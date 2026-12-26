{{-- Status, severity and corporation of the proposal in $p. --}}
<span class="badge {{ ['waiting' => 'badge-info', 'approved' => 'badge-success', 'declined' => 'badge-danger'][$p->status] ?? 'badge-secondary' }}">{{ trans('hr-manager::proposals.status_' . $p->status) }}</span>
<span class="badge {{ ['low' => 'badge-secondary', 'medium' => 'badge-warning', 'high' => 'badge-danger'][$p->severity] ?? 'badge-secondary' }}">{{ strtoupper($p->severity) }}</span>
<span class="badge badge-secondary"><i class="fas {{ $p->corporation_id ? 'fa-building' : 'fa-globe' }}"></i> {{ $p->corporation_id ? ($corporations[$p->corporation_id] ?? ('#' . $p->corporation_id)) : trans('hr-manager::proposals.scope_all') }}</span>
