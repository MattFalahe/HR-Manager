{{-- What one corporation picked, under Settings, My Corp.

     $mcId   corporation id, or __CORP__ in the blank the browser copies
     $mcRow  name, level, alt_days, alt_requests
     $mcNew  added on the page and not saved yet --}}
<div class="hr-my-corp-row" data-corp="{{ $mcId }}"
     style="border: 1px solid var(--hr-border, #2a3f5f); border-radius: 8px; padding: 14px 14px 0; margin-bottom: 16px; background: var(--hr-dark-card, rgba(255,255,255,0.02));">
    @if($mcNew)
        <input type="hidden" name="my_corp_added[]" value="{{ $mcId }}">
    @endif
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-2" style="gap: 8px;">
        <strong style="color: var(--hr-text-white);"><i class="fas fa-building" style="opacity: 0.7;"></i> <span data-mc="name">{{ $mcRow['name'] }}</span></strong>
        <button type="button" class="btn btn-sm btn-hr-secondary btn-icon" data-mc="remove">
            <i class="fas fa-undo"></i> {{ trans('hr-manager::settings.my_corp_to_defaults') }}
        </button>
    </div>
    <div class="form-row">
        <div class="form-group col-md-5">
            <label for="corp-figures-{{ $mcId }}">{{ trans('hr-manager::settings.my_corp_figures') }}</label>
            <select class="form-control" id="corp-figures-{{ $mcId }}" name="corp_figures[{{ $mcId }}]">
                @foreach(\HrManager\Services\CorpFiguresService::LEVELS as $level)
                    <option value="{{ $level }}" {{ $mcRow['level'] === $level ? 'selected' : '' }}>{{ trans('hr-manager::settings.my_corp_level_' . $level) }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group col-md-3">
            <label for="alt-days-{{ $mcId }}">{{ trans('hr-manager::settings.my_corp_alt_days') }}</label>
            <input type="number" class="form-control" id="alt-days-{{ $mcId }}" name="survey_alt_days[{{ $mcId }}]"
                   min="0" max="{{ \HrManager\Services\VoteValueService::ALT_DAYS_TO }}" value="{{ $mcRow['alt_days'] }}">
        </div>
        <div class="form-group col-md-4">
            <label for="alt-requests-{{ $mcId }}">{{ trans('hr-manager::settings.my_corp_alt_requests') }}</label>
            <select class="form-control" id="alt-requests-{{ $mcId }}" name="alt_request_expected[{{ $mcId }}]">
                <option value="1" {{ $mcRow['alt_requests'] ? 'selected' : '' }}>{{ trans('hr-manager::settings.my_corp_alt_requests_on') }}</option>
                <option value="0" {{ $mcRow['alt_requests'] ? '' : 'selected' }}>{{ trans('hr-manager::settings.my_corp_alt_requests_off') }}</option>
            </select>
        </div>
    </div>
</div>
