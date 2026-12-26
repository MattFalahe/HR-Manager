{{-- The scopes tokens lack, the most missed first. Takes $byScope (count by
     scope) and $pluginScopes. --}}
@php $shown = array_slice($byScope, 0, 5, true); @endphp
<ul class="mb-0 mt-1 pl-3" style="font-size: 0.82rem; color: var(--hr-text-light);">
    @foreach($shown as $scope => $n)
        <li>
            <code style="word-break: break-all;">{{ $scope }}</code>: {{ trans_choice('hr-manager::corp-health.token_cov_by_scope_n', $n) }}
            @if(in_array($scope, $pluginScopes, true))
                <span class="badge badge-secondary"><i class="fas fa-puzzle-piece"></i> {{ trans('hr-manager::corp-health.token_cov_plugin') }}</span>
            @endif
        </li>
    @endforeach
    @if(count($byScope) > count($shown))
        <li>{{ trans_choice('hr-manager::corp-health.token_cov_by_scope_more', count($byScope) - count($shown)) }}</li>
    @endif
</ul>
