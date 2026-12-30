{{-- The days of one leave, the same for HR and for the member. --}}
<strong>{{ $leave->ends_on ? trans('hr-manager::leave.dates', ['from' => $leave->starts_on->format('j M Y'), 'to' => $leave->ends_on->format('j M Y')]) : trans('hr-manager::leave.dates_open', ['from' => $leave->starts_on->format('j M Y')]) }}</strong>
@if($leave->days())
    <small class="text-muted text-nowrap">{{ trans_choice('hr-manager::leave.days', $leave->days(), ['n' => $leave->days()]) }}</small>
@endif
