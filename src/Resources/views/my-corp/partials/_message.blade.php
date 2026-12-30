{{-- The message HR leaves for members. --}}
<div class="mc-panel mc-from-hr">
    <h5><i class="fas fa-bullhorn"></i> {{ trans('hr-manager::my-corp.message_title') }}</h5>
    <div class="mc-message">
        {!! \HrManager\Support\MemberText::html($message) !!}
    </div>
</div>
