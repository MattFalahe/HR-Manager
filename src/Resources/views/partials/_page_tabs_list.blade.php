{{-- The tabs themselves, for the head of a card. See _page_tabs. --}}
@push('head')
@include('hr-manager::partials._card_tabs_styles')
@endpush
<ul class="nav nav-tabs">
    @foreach($pageTabs['tabs'] as $key => $pageTab)
        @php $isOpen = $key === $pageTabs['current']; @endphp
        <li class="nav-item">
            <a class="nav-link {{ $isOpen ? 'active' : '' }}" href="{{ $pageTab['url'] }}" @if($isOpen) aria-current="page" @endif>
                <i class="fas {{ $pageTab['icon'] }}"></i> {{ trans('hr-manager::menu.tab_' . $key) }}
                @if($pageTab['waiting'] > 0)
                    <span class="badge badge-danger ml-1" title="{{ trans('hr-manager::menu.waiting') }}">{{ $pageTab['waiting'] }}</span>
                @endif
            </a>
        </li>
    @endforeach
</ul>
{{-- SeAT marks a menu entry only when the address is exactly its own, and the
     tabs have addresses of their own. The menu comes before the page. --}}
<script>
    document.querySelectorAll('.main-sidebar a[href="{{ route($pageTabs['entry']) }}"]').forEach(link => link.classList.add('active'));
</script>
