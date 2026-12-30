{{-- The tabs of pages that share a menu entry. Expects $pageTabs from the
     SharesMenuEntry trait; include it first inside .hr-manager-wrapper. --}}
<div class="card card-dark card-tabs hr-corp-tabs">
    <div class="card-header p-0 pt-1">
        @include('hr-manager::partials._page_tabs_list')
    </div>
</div>
