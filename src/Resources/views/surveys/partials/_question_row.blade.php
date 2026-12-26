{{-- One question in the editor. Field names are set by the page's script when
     the form is sent, since rows move. Takes $row and $typeLabels. --}}
<div class="q-row card card-dark mb-2" data-type="{{ $row['type'] ?? 'long' }}">
    <div class="card-body py-2">
        <div class="form-row align-items-center">
            <div class="col-lg-2 col-md-4 mb-1">
                <select class="form-control form-control-sm q-type" aria-label="{{ trans('hr-manager::surveys.type') }}">
                    @foreach($typeLabels as $type => $label)
                        <option value="{{ $type }}" {{ ($row['type'] ?? '') === $type ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-lg-7 col-md-8 mb-1">
                <input type="text" class="form-control form-control-sm q-prompt" maxlength="500"
                       placeholder="{{ trans('hr-manager::surveys.prompt') }}" value="{{ $row['prompt'] ?? '' }}">
            </div>
            <div class="col-lg-3 mb-1 text-right q-tools">
                <span class="custom-control custom-checkbox d-inline-block mr-2 q-required-wrap">
                    @php $requiredId = 'qr' . bin2hex(random_bytes(4)); @endphp
                    <input type="checkbox" class="custom-control-input q-required" id="{{ $requiredId }}" value="1" {{ !empty($row['required']) ? 'checked' : '' }}>
                    <label class="custom-control-label small" for="{{ $requiredId }}">{{ trans('hr-manager::surveys.required') }}</label>
                </span>
                <button type="button" class="btn btn-xs btn-hr-secondary q-up" title="{{ trans('hr-manager::surveys.move_up') }}"><i class="fas fa-arrow-up"></i></button>
                <button type="button" class="btn btn-xs btn-hr-secondary q-down" title="{{ trans('hr-manager::surveys.move_down') }}"><i class="fas fa-arrow-down"></i></button>
                <button type="button" class="btn btn-xs btn-outline-danger q-remove" title="{{ trans('hr-manager::surveys.remove') }}"><i class="fas fa-times"></i></button>
            </div>
        </div>
        <input type="text" class="form-control form-control-sm q-help mt-1" maxlength="500"
               placeholder="{{ trans('hr-manager::surveys.help') }}" value="{{ $row['help'] ?? '' }}">
        <div class="q-options-wrap mt-1">
            <textarea class="form-control form-control-sm q-options" rows="4" placeholder="{{ trans('hr-manager::surveys.options') }}">{{ is_array($row['options'] ?? null) ? implode("\n", $row['options']) : ($row['options'] ?? '') }}</textarea>
        </div>
    </div>
</div>
