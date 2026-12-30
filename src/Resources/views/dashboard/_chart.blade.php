{{-- Twelve months of bars. Takes $bars, each with month, tip, up and down: what is
     drawn above and below the line, a colour and a number each. Both halves share
     one scale, so a month with more people leaving than joining looks like one. --}}
@php
    $most = max(1, ...array_map(fn ($bar) => max(array_sum($bar['up']), array_sum($bar['down'] ?? [])), $bars));
    $both = isset($bars[0]['down']);
    $edge = fn (int $i) => $i < 4 ? 'near-start' : ($i > count($bars) - 5 ? 'near-end' : '');
    $high = fn (int $n) => 'height: calc((100% - 22px) * ' . round($n / $most, 4) . ');';
@endphp
<div class="flow-bars" aria-hidden="true">
    @foreach($bars as $i => $bar)
        <div class="flow-bar {{ $edge($i) }}" data-tip="{{ $bar['tip'] }}">
            <div class="flow-half up {{ $both ? '' : 'tall' }}">
                @if(array_sum($bar['up']) > 0)
                    <b>{{ array_sum($bar['up']) }}</b>
                    @foreach(array_reverse(array_filter($bar['up'])) as $what => $n)
                        <span class="flow-{{ $what }}" style="{{ $high($n) }}"></span>
                    @endforeach
                @endif
            </div>
            @if($both)
                <div class="flow-half down">
                    @if(array_sum($bar['down']) > 0)
                        @foreach(array_filter($bar['down']) as $what => $n)
                            <span class="flow-{{ $what }}" style="{{ $high($n) }}"></span>
                        @endforeach
                        <b>{{ array_sum($bar['down']) }}</b>
                    @endif
                </div>
            @endif
        </div>
    @endforeach
</div>
<div class="flow-months" aria-hidden="true">
    @foreach($bars as $i => $bar)
        <span>{{ $bar['month']->format('M') }}@if($i === 0 || $bar['month']->month === 1)<br>{{ $bar['month']->format('Y') }}@endif</span>
    @endforeach
</div>
