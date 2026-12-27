{{-- The member's characters side by side. Takes $people (figures by character),
     $names, $totals, $columns ([field => [label, formatter]]) and $open. Shows
     only the figures somebody has, and nothing at all for a single character. --}}
@php
    $columns = array_filter($columns, fn ($field) => ($totals[$field] ?? 0) > 0, ARRAY_FILTER_USE_KEY);
    $people = array_filter($people, fn ($own) => array_filter(array_intersect_key($own, $columns)) !== []);

    // Months from before HR kept the characters apart are in the totals only.
    // A shared kill makes the characters add up to more, which leaves nothing.
    $rest = [];
    foreach (array_keys($columns) as $field) {
        $left = $totals[$field] - array_sum(array_column($people, $field));
        $rest[$field] = $left > max(0.5, $totals[$field] * 0.001) ? $left : 0;
    }
    $rest = array_filter($rest);

    $sortBy = array_key_first(array_intersect_key(array_flip(['pve_isk', 'ratting', 'mined_isk', 'ore', 'kills']), $columns)) ?? array_key_first($columns);
    uasort($people, fn ($a, $b) => ($b[$sortBy] ?? 0) <=> ($a[$sortBy] ?? 0));
    $sharedKills = isset($columns['kills']) && array_sum(array_column($people, 'kills')) > $totals['kills'];
@endphp
@if(count($people) > 1 || ($people && $rest))
    <details class="mc-by-character" @if($open) open @endif>
        <summary>{{ trans('hr-manager::my-corp.by_character') }}</summary>
        <div class="table-responsive">
            <table class="table table-sm mb-0">
                <thead>
                    <tr>
                        <th>{{ trans('hr-manager::my-corp.col_character') }}</th>
                        @foreach($columns as [$label, $format])
                            <th class="text-right">{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($people as $id => $own)
                        <tr>
                            <td class="mc-who"><img src="https://images.evetech.net/characters/{{ $id }}/portrait?size=32" alt="" loading="lazy">{{ $names[$id] ?? ('#' . $id) }}</td>
                            @foreach($columns as $field => [$label, $format])
                                <td class="text-right">{!! ($own[$field] ?? 0) > 0 ? e($format($own[$field])) : '<span class="text-muted">&ndash;</span>' !!}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    @if($rest)
                        <tr>
                            <td>{{ trans('hr-manager::my-corp.not_split') }}</td>
                            @foreach($columns as $field => [$label, $format])
                                <td class="text-right">{!! isset($rest[$field]) ? e($format($rest[$field])) : '<span class="text-muted">&ndash;</span>' !!}</td>
                            @endforeach
                        </tr>
                    @endif
                </tbody>
                <tfoot>
                    <tr>
                        <th>{{ trans('hr-manager::my-corp.together') }}</th>
                        @foreach($columns as $field => [$label, $format])
                            <th class="text-right">{{ $format($totals[$field]) }}</th>
                        @endforeach
                    </tr>
                </tfoot>
            </table>
        </div>
        @if($rest)
            <p class="mc-table-note">{{ trans('hr-manager::my-corp.not_split_note') }}</p>
        @endif
        @if($sharedKills)
            <p class="mc-table-note">{{ trans('hr-manager::my-corp.shared_kills') }}</p>
        @endif
    </details>
@endif
