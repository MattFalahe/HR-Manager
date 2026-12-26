{{-- The message HR leaves for members. Markdown, with any HTML stripped and
     only safe links kept, since a director typed it but every member reads it. --}}
<div class="mc-panel mc-from-hr">
    <h5><i class="fas fa-bullhorn"></i> {{ trans('hr-manager::my-corp.message_title') }}</h5>
    <div class="mc-message">
        {!! \Illuminate\Support\Str::markdown($message, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
    </div>
</div>
