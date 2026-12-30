{{-- The form first: most people come here to ask. --}}
@php
    $eveToday = now()->toDateString();
    // Somebody who is away already most likely wants to add to it.
    $lastDay = $ownLeaves->filter(fn ($l) => $l->isOpen() && $l->ends_on !== null)->max(fn ($l) => $l->ends_on->toDateString());
    $firstDay = $lastDay && $lastDay >= $eveToday ? \Carbon\Carbon::parse($lastDay)->addDay()->toDateString() : '';
    $maxDays = \HrManager\Services\LeaveService::MAX_DAYS;
@endphp
<div class="row">
    <div class="col-lg-6 mb-4">
        <div class="mc-head">
            <h4><i class="fas fa-umbrella-beach"></i> {{ trans('hr-manager::leave.ask_title') }}</h4>
        </div>
        <form method="POST" action="{{ route('hr-manager.my-corp.leave.ask') }}" class="mc-panel" id="mc-leave-form">
            @csrf
            <input type="hidden" name="corporation_id" value="{{ $corporationId }}">
            <p>{{ trans('hr-manager::leave.ask_body') }}</p>
            <div class="mc-dates">
                <div class="form-group">
                    <label for="mc-leave-from">{{ trans('hr-manager::leave.from') }}</label>
                    <input type="date" id="mc-leave-from" name="from" class="form-control" required min="{{ $eveToday }}" max="{{ now()->addDays($maxDays)->toDateString() }}" value="{{ old('from', $firstDay) }}">
                </div>
                <div class="form-group">
                    <label for="mc-leave-to">{{ trans('hr-manager::leave.to') }}</label>
                    <input type="date" id="mc-leave-to" name="to" class="form-control" required min="{{ $eveToday }}" value="{{ old('to') }}">
                </div>
            </div>
            <small class="text-muted d-block mb-3">{{ trans('hr-manager::leave.dates_help') }}</small>
            <div class="form-group">
                <label for="mc-leave-reason">{{ trans('hr-manager::leave.reason') }}</label>
                <textarea id="mc-leave-reason" name="reason" class="form-control" rows="3" maxlength="{{ \HrManager\Services\LeaveService::MAX_TEXT }}">{{ old('reason') }}</textarea>
                <small class="text-muted">{{ trans('hr-manager::leave.reason_help') }}</small>
            </div>
            <button type="submit" class="btn btn-hr-primary"><i class="fas fa-paper-plane"></i> {{ trans('hr-manager::leave.ask') }}</button>
        </form>
    </div>

    <div class="col-lg-6">
        <div class="mc-head">
            <h4><i class="fas fa-calendar-alt"></i> {{ trans('hr-manager::leave.yours_title') }}</h4>
        </div>
        @if($ownLeaves->isEmpty())
            <p class="text-muted">{{ trans('hr-manager::leave.yours_none') }}</p>
        @endif
        @foreach($ownLeaves as $leave)
            <div class="mc-panel mc-leave {{ $leave->isRunning() ? 'now' : '' }}">
                <div class="mc-leave-top">
                    <span>@include('hr-manager::leave._dates')</span>
                    <span>
                        @if($leave->member_unread)
                            <span class="badge badge-danger">{{ trans('hr-manager::leave.new_answer') }}</span>
                        @endif
                        @include('hr-manager::leave._status')
                    </span>
                </div>
                @if($leave->by_hr)
                    <small class="text-muted d-block">{{ trans('hr-manager::leave.by_hr') }}</small>
                @endif
                @if($leave->status === 'over' && $leave->back_on)
                    <small class="text-muted d-block">{{ trans('hr-manager::leave.back_early', ['date' => $leave->back_on->format('j M Y')]) }}</small>
                @endif
                @if($leaveOnHold && in_array($leave->status, ['approved', 'running'], true))
                    <div class="mc-alt-warn"><i class="fas fa-exclamation-triangle"></i> {{ trans('hr-manager::leave.on_hold') }}</div>
                @endif
                @if($leave->reason)
                    <div class="mc-said-text mt-1">{{ $leave->reason }}</div>
                @endif
                @if($leave->answer)
                    <div class="mc-said hr mt-2 mb-0"><div class="mc-said-text">{{ $leave->answer }}</div></div>
                @endif
                @if($leave->isOpen())
                    <form method="POST" action="{{ route('hr-manager.my-corp.leave.end', $leave->id) }}" onsubmit="return confirm(@js(trans('hr-manager::leave.' . ($leave->isRunning() ? 'back_confirm' : 'withdraw_confirm'))));">
                        @csrf
                        <button type="submit" class="btn btn-sm {{ $leave->isRunning() ? 'btn-hr-primary' : 'mc-quiet' }}">{{ trans('hr-manager::leave.' . ($leave->isRunning() ? 'back_button' : 'withdraw')) }}</button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>
</div>

@push('javascript')
<script>
    // The last day can't be before the first one. The server checks it again.
    (function () {
        var from = document.getElementById('mc-leave-from');
        var to = document.getElementById('mc-leave-to');
        if (!from || !to) { return; }
        function keep() {
            if (from.value) {
                to.min = from.value;
                if (to.value && to.value < from.value) { to.value = from.value; }
            }
        }
        from.addEventListener('change', keep);
        keep();
    })();
</script>
@endpush
