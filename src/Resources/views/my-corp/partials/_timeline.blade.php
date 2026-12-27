{{-- Every join and departure of the account's characters in this corporation,
     with a few landmarks between them. --}}
@php
    $tlEvents = $timeline['events'];
    $tlChars = $timeline['characters'];
    $tlCorps = $timeline['corporations'];
    $tlTypes = $timeline['types'];
@endphp
<div class="mc-head">
    <h4><i class="fas fa-stream"></i> {{ trans('hr-manager::my-corp.timeline_title') }}</h4>
</div>
        @if(empty($tlEvents))
            <p class="text-muted mb-0">{{ trans('hr-manager::my-corp.timeline_empty') }}</p>
        @else
            @php $tlYear = null; @endphp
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
                                $icon = 'fa-sign-in-alt';
                                break;
                            case 'left':
                                $text = $other ? trans('hr-manager::my-corp.tl_left_to', ['character' => $who, 'corp' => $other]) : trans('hr-manager::my-corp.tl_left', ['character' => $who]);
                                $class = 'left';
                                $icon = 'fa-sign-out-alt';
                                break;
                            case 'first_kill':
                                $text = trans('hr-manager::my-corp.tl_first_kill');
                                $class = 'landmark';
                                $icon = 'fa-crosshairs';
                                break;
                            case 'biggest_kill':
                                $text = trans('hr-manager::my-corp.tl_biggest_kill', ['ship' => $tlTypes[$e['type_id']] ?? ('#' . $e['type_id'])]);
                                $class = 'landmark';
                                $icon = 'fa-crosshairs';
                                break;
                            case 'best_kills':
                                $text = trans('hr-manager::my-corp.tl_best_kills', ['n' => number_format($e['value'])]);
                                $class = 'landmark';
                                $icon = 'fa-star';
                                break;
                            case 'best_pve_isk':
                                $text = trans('hr-manager::my-corp.tl_best_pve_isk', ['isk' => \HrManager\Support\Figures::isk($e['value'])]);
                                $class = 'landmark';
                                $icon = 'fa-star';
                                break;
                            default:
                                $text = trans('hr-manager::my-corp.tl_best_mined_m3', ['m3' => \HrManager\Support\Figures::m3($e['value'])]);
                                $class = 'landmark';
                                $icon = 'fa-star';
                        }
                        $when = $isMonth ? $e['at']->format('F Y') : $e['at']->format('j F Y');
                        $newYear = $e['at']->format('Y') !== $tlYear;
                        $tlYear = $e['at']->format('Y');
                    @endphp
                    @if($newYear)
                        <li class="mc-tl-year">{{ $tlYear }}</li>
                    @endif
                    <li class="{{ $class }}">
                        <span class="mc-tl-node"><i class="fas {{ $icon }}"></i></span>
                        <span class="mc-tl-date">{{ $when }}</span>
                        {{ $text }}
                    </li>
                @endforeach
            </ul>
        @endif
