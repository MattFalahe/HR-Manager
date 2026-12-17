{{-- Every join and departure of the account's characters in this corporation,
     with a few landmarks between them. --}}
@php
    $tlEvents = $timeline['events'];
    $tlChars = $timeline['characters'];
    $tlCorps = $timeline['corporations'];
    $tlTypes = $timeline['types'];
@endphp
<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-stream"></i> {{ trans('hr-manager::my-corp.timeline_title') }}</h3>
    </div>
    <div class="card-body">
        @if(empty($tlEvents))
            <p class="text-muted mb-0">{{ trans('hr-manager::my-corp.timeline_empty') }}</p>
        @else
            <ul class="mc-timeline">
                @foreach($tlEvents as $e)
                    @php
                        $who = $e['character_id'] ? ($tlChars[$e['character_id']] ?? ('#' . $e['character_id'])) : null;
                        $other = $e['corporation_id'] ? ($tlCorps[$e['corporation_id']] ?? null) : null;
                        $isMonth = str_starts_with($e['kind'], 'best_');
                        switch ($e['kind']) {
                            case 'joined':
                                $text = $other ? trans('hr-manager::my-corp.tl_joined_from', ['character' => $who, 'corp' => $other]) : trans('hr-manager::my-corp.tl_joined', ['character' => $who]);
                                $class = '';
                                break;
                            case 'left':
                                $text = $other ? trans('hr-manager::my-corp.tl_left_to', ['character' => $who, 'corp' => $other]) : trans('hr-manager::my-corp.tl_left', ['character' => $who]);
                                $class = 'left';
                                break;
                            case 'first_kill':
                                $text = trans('hr-manager::my-corp.tl_first_kill');
                                $class = 'mark';
                                break;
                            case 'biggest_kill':
                                $text = trans('hr-manager::my-corp.tl_biggest_kill', ['ship' => $tlTypes[$e['type_id']] ?? ('#' . $e['type_id'])]);
                                $class = 'mark';
                                break;
                            case 'best_kills':
                                $text = trans('hr-manager::my-corp.tl_best_kills', ['n' => number_format($e['value'])]);
                                $class = 'mark';
                                break;
                            case 'best_pve_isk':
                                $text = trans('hr-manager::my-corp.tl_best_pve_isk', ['isk' => \HrManager\Support\Figures::isk($e['value'])]);
                                $class = 'mark';
                                break;
                            default:
                                $text = trans('hr-manager::my-corp.tl_best_mined_m3', ['m3' => \HrManager\Support\Figures::m3($e['value'])]);
                                $class = 'mark';
                        }
                        $when = $isMonth ? $e['at']->format('F Y') : $e['at']->format('j F Y');
                    @endphp
                    <li class="{{ $class }}">
                        <span class="mc-tl-date">{{ $when }}</span>
                        {{ $text }}
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
