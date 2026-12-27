{{-- Squads HR picked out for this corporation. Every button here posts to
     SeAT's own squad pages, which come back to this tab. --}}
<div class="mc-head">
    <h4><i class="fas fa-user-friends"></i> {{ trans('hr-manager::my-corp.squads_title') }}</h4>
</div>
<div class="mc-squads">
    @foreach($squads as $s)
        <div class="mc-panel mc-squad">
            <div class="mc-squad-top">
                @if($s['logo'])
                    <img src="{{ $s['logo'] }}" alt="">
                @else
                    <span class="mc-tile-icon"><i class="fas fa-user-friends"></i></span>
                @endif
                <div>
                    <h5>{{ $s['name'] }}</h5>
                    <a href="{{ route('seatcore::squads.show', $s['id']) }}">{{ trans('hr-manager::my-corp.squad_open') }}</a>
                </div>
                @if($s['state'] === 'in')
                    <span class="badge badge-success">{{ trans('hr-manager::my-corp.squad_in') }}</span>
                @endif
            </div>
            @if($s['about'] !== '')
                <p>{{ $s['about'] }}</p>
            @endif

            @if($s['state'] === 'applied')
                <form method="POST" action="{{ route('seatcore::squads.applications.cancel', $s['id']) }}">
                    @csrf
                    <input type="hidden" name="_method" value="DELETE">
                    <p class="mc-squad-note">
                        <i class="fas fa-hourglass-half"></i>
                        {{ $s['applied_at'] ? trans('hr-manager::my-corp.squad_applied_on', ['date' => $s['applied_at']->format('j M Y')]) : trans('hr-manager::my-corp.squad_applied') }}
                    </p>
                    <button type="submit" class="btn btn-sm mc-quiet">{{ trans('hr-manager::my-corp.squad_withdraw') }}</button>
                </form>
            @elseif($s['state'] === 'open')
                <form method="POST" action="{{ route('seatcore::squads.applications.store', $s['id']) }}">
                    @csrf
                    @if($s['moderated'])
                        <label for="squad-message-{{ $s['id'] }}" class="small mb-1">{{ trans('hr-manager::my-corp.squad_message') }}</label>
                        <input type="text" id="squad-message-{{ $s['id'] }}" name="message" class="form-control form-control-sm mb-2" maxlength="500" required value="{{ trans('hr-manager::my-corp.squad_message_default') }}">
                        <button type="submit" class="btn btn-sm btn-hr-primary"><i class="fas fa-paper-plane"></i> {{ trans('hr-manager::my-corp.squad_apply') }}</button>
                    @else
                        <p class="mc-squad-note">{{ trans('hr-manager::my-corp.squad_at_once') }}</p>
                        <button type="submit" class="btn btn-sm btn-hr-primary"><i class="fas fa-sign-in-alt"></i> {{ trans('hr-manager::my-corp.squad_join') }}</button>
                    @endif
                </form>
            @elseif($s['state'] === 'no')
                <p class="mc-squad-note"><i class="fas fa-ban"></i> {{ trans('hr-manager::my-corp.squad_not_eligible') }}</p>
            @elseif($s['state'] === 'unknown')
                <p class="mc-squad-note"><i class="fas fa-question-circle"></i> {{ trans('hr-manager::my-corp.squad_unknown') }}</p>
            @endif
        </div>
    @endforeach
</div>
