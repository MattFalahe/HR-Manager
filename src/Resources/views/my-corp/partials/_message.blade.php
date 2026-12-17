{{-- The message HR leaves for members. Markdown, with any HTML stripped and
     only safe links kept, since a director typed it but every member reads it. --}}
<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-bullhorn"></i> {{ trans('hr-manager::my-corp.message_title') }}</h3>
    </div>
    <div class="card-body">
        @if($message !== '')
            <div class="mc-message">
                {!! \Illuminate\Support\Str::markdown($message, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
            </div>
        @else
            <p class="text-muted mb-0">{{ trans('hr-manager::my-corp.message_empty') }}</p>
        @endif

        @if($canEditMessage)
            <details class="mt-3">
                <summary class="text-muted"><i class="fas fa-pen"></i> {{ trans('hr-manager::my-corp.message_edit') }}</summary>
                <form method="POST" action="{{ route('hr-manager.surveys.message') }}" class="mt-2">
                    @csrf
                    <input type="hidden" name="corporation_id" value="{{ $corporationId }}">
                    <textarea name="message" rows="6" maxlength="4000" class="form-control">{{ old('message', $message) }}</textarea>
                    <small class="form-text text-muted">{{ trans('hr-manager::my-corp.message_help') }} {{ trans('hr-manager::my-corp.message_directors') }}</small>
                    <button type="submit" class="btn btn-sm btn-hr-primary mt-2">{{ trans('hr-manager::my-corp.message_save') }}</button>
                </form>
            </details>
        @endif
    </div>
</div>
