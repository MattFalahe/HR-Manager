{{-- The corp's welcome message for this applicant: where it stands, and a
     button to send it now. $welcome comes from OnboardingService::statusFor(). --}}
@php
    $canSend = $welcome['has_account'] && $welcome['webhook'];
    $sentBefore = $welcome['state'] === 'sent';
@endphp
<div class="card card-dark mb-3">
    <div class="card-header">
        <h3 class="card-title">
            <i class="fas fa-hand-holding-heart"></i> {{ trans('hr-manager::applications.welcome_heading') }}
        </h3>
    </div>
    <div class="card-body">
        <p class="mb-2" style="color: var(--hr-text-light); font-size: 0.9rem;">
            @if($sentBefore && $welcome['actor_user_id'])
                <i class="fas fa-check-circle" style="color: var(--hr-success, #28a745);"></i>
                {{ trans('hr-manager::applications.welcome_sent_by', ['name' => $userNames[$welcome['actor_user_id']] ?? ('User #' . $welcome['actor_user_id'])]) }}
                @hrDate($welcome['at'])
            @elseif($sentBefore)
                <i class="fas fa-check-circle" style="color: var(--hr-success, #28a745);"></i>
                {{ trans('hr-manager::applications.welcome_sent_auto') }}
                @hrDate($welcome['at'])
            @elseif($welcome['state'] === 'queued' && $welcome['automatic'])
                <i class="fas fa-clock" style="color: var(--hr-warning, #ffc107);"></i>
                {{ trans('hr-manager::applications.welcome_queued') }}
            @elseif($welcome['state'] === 'queued')
                <i class="fas fa-pause-circle" style="color: var(--hr-text-muted);"></i>
                {{ trans('hr-manager::applications.welcome_queued_off') }}
            @elseif($welcome['state'] === 'unconfirmed')
                <i class="fas fa-question-circle" style="color: var(--hr-warning, #ffc107);"></i>
                {{ trans('hr-manager::applications.welcome_unconfirmed') }}
            @else
                {{ trans('hr-manager::applications.welcome_none') }}
            @endif
        </p>

        @if(!$welcome['has_account'])
            <p class="mb-2" style="color: var(--hr-text-muted); font-size: 0.85rem;">{{ trans('hr-manager::applications.welcome_result_no_account') }}</p>
        @elseif(!$welcome['webhook'])
            <p class="mb-2" style="color: var(--hr-text-muted); font-size: 0.85rem;">{{ trans('hr-manager::applications.welcome_result_no_webhook') }}</p>
        @elseif(!$sentBefore && $welcome['discord_linked'] === false)
            <p class="mb-2" style="color: var(--hr-text-muted); font-size: 0.85rem;">{{ trans('hr-manager::applications.welcome_not_linked') }}</p>
        @elseif(!$sentBefore && !$welcome['in_corp'])
            <p class="mb-2" style="color: var(--hr-text-muted); font-size: 0.85rem;">{{ trans('hr-manager::applications.welcome_not_in_corp') }}</p>
        @endif

        <button type="button" class="btn btn-hr-secondary btn-sm btn-block btn-icon" data-toggle="modal" data-target="#sendWelcomeModal" {{ $canSend ? '' : 'disabled' }}>
            <i class="fas fa-paper-plane"></i> {{ trans($sentBefore ? 'hr-manager::applications.welcome_send_again' : 'hr-manager::applications.welcome_send') }}
        </button>
    </div>
</div>

@if($canSend)
@push('hr-modals')
@include('hr-manager::partials._hr_modal_button_styles')
<div class="modal fade" id="sendWelcomeModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form method="POST" action="{{ route('hr-manager.applications.send-welcome', $application->id) }}"
                  onsubmit="this.querySelector('[type=submit]').disabled = true;">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">{{ trans('hr-manager::applications.welcome_heading') }}</h5>
                    <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                </div>
                <div class="modal-body">
                    <p>{{ trans($sentBefore ? 'hr-manager::applications.welcome_modal_again' : 'hr-manager::applications.welcome_modal_intro') }}</p>
                    <div style="white-space: pre-wrap; overflow-wrap: anywhere; max-height: 45vh; overflow-y: auto; padding: 10px 12px; border: 1px solid rgba(127, 127, 127, 0.4); border-radius: 6px; font-size: 0.9rem;">{{ $welcome['preview'] }}</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-hr-secondary" data-dismiss="modal">{{ trans('hr-manager::settings.cancel') }}</button>
                    <button type="submit" class="btn btn-hr-primary btn-icon">
                        <i class="fas fa-paper-plane"></i> {{ trans('hr-manager::applications.welcome_send') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endpush

@push('javascript')
<script>
// Same reason as the note dialog: inside SeAT's content wrapper it can end up
// under its own backdrop.
$(document).on('show.bs.modal', '#sendWelcomeModal', function () {
    if (!$(this).parent().is('body')) {
        $(this).appendTo('body');
    }
});
</script>
@endpush
@endif
