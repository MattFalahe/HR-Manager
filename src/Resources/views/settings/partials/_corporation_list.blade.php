{{-- What the dropdowns of _corporation_select are filled from. Once per page,
     below the last of them. --}}
<template id="hrCorporationList">@include('hr-manager::partials._corporation_options', ['picked' => 0])</template>
<script>
(function () {
    var list = document.getElementById('hrCorporationList');
    if (!list || !list.content) { return; }

    document.querySelectorAll('select[data-hr-corporations]').forEach(function (select) {
        var own = select.querySelector('option[data-hr-picked]');
        select.appendChild(list.content.cloneNode(true));
        if (!own) { return; }

        // A corporation SeAT has since forgotten is not in the list. Its own
        // option stays then, so saving the form does not change it.
        var id = own.value;
        if (select.querySelectorAll('option[value="' + id + '"]').length > 1) {
            own.remove();
        }
        select.value = id;
    });
})();
</script>
