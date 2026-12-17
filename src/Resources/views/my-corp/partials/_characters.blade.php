{{-- The member's own characters: where each is and whether its key works. --}}
<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-users"></i> {{ trans('hr-manager::my-corp.characters_title') }}</h3>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0">
            <thead>
                <tr>
                    <th>{{ trans('hr-manager::my-corp.character') }}</th>
                    <th></th>
                    <th>{{ trans('hr-manager::my-corp.esi_key') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($characters as $c)
                    <tr>
                        <td>
                            <img src="https://images.evetech.net/characters/{{ $c['character_id'] }}/portrait?size=32" alt="" class="mc-type-icon">
                            {{ $c['name'] }}
                            @if($c['main'])
                                <span class="badge badge-hr badge-applied ml-1">{{ trans('hr-manager::my-corp.main') }}</span>
                            @endif
                        </td>
                        <td>
                            @if($c['in_corp'])
                                <span class="text-success">{{ trans('hr-manager::my-corp.in_corp') }}</span>
                            @else
                                <span class="text-muted">{{ trans('hr-manager::my-corp.elsewhere') }}</span>
                            @endif
                        </td>
                        <td>
                            @if($c['token_ok'])
                                <span class="text-success"><i class="fas fa-check"></i> {{ trans('hr-manager::my-corp.key_ok') }}</span>
                            @else
                                <span class="text-danger"><i class="fas fa-times"></i> {{ trans('hr-manager::my-corp.key_lost') }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="card-footer">
        <small class="text-muted d-block mb-2">{{ trans('hr-manager::my-corp.characters_help') }}</small>
        <a href="{{ route('seatcore::auth.eve') }}" class="btn btn-sm btn-hr-secondary"><i class="fas fa-link"></i> {{ trans('hr-manager::my-corp.fix_key') }}</a>
    </div>
</div>
