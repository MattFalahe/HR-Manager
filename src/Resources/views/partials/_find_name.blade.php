{{--
    Search by name, for every field that takes characters, corporations or
    alliances. Include it once on a page and mark each field with what it takes:

        <textarea name="..." data-hr-find="character,corporation,alliance">

    A list gets a search above it, and what is picked becomes a line of its own.
    A text field suggests while somebody types in it. A number field gets a
    search above it that fills in the ID. The field itself stays an ordinary
    one, so typing and pasting work as they do without the search.
--}}
@php
    $hrFind = [
        'url'   => route('hr-manager.names.find', [], false),
        'min'   => \HrManager\Services\NameSearchService::MIN_LENGTH,
        'max'   => \HrManager\Services\NameSearchService::MAX_LENGTH,
        'words' => trans('hr-manager::find'),
    ];
@endphp
@once
@push('head')
<style>
    .hr-find { position: relative; }
    .hr-find-bar { margin-bottom: 6px; }
    .hr-find-bar .fa-search { position: absolute; left: 11px; top: 50%; transform: translateY(-50%); color: #9ca3af; pointer-events: none; }
    .hr-find-bar input.form-control { padding-left: 32px; }
    .hr-find-list {
        position: absolute; left: 0; right: 0; top: 100%; z-index: 1060;
        margin: 2px 0 0; padding: 4px; list-style: none;
        background: #1e222b; color: #d1d1d1;
        border: 1px solid #454d55; border-radius: 5px;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.45);
        max-height: 320px; overflow-y: auto;
    }
    .hr-find-list[hidden] { display: none; }
    .hr-find-list li { padding: 7px 10px; border-radius: 4px; }
    .hr-find-list li[role="option"] { display: flex; align-items: baseline; gap: 9px; cursor: pointer; }
    .hr-find-list li[role="option"]:hover, .hr-find-list li.on { background: rgba(102, 126, 234, 0.28); color: #fff; }
    .hr-find-list li > i { width: 16px; text-align: center; color: #8b9cf0; flex: none; }
    .hr-find-who { flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere; }
    .hr-find-who small, .hr-find-kind, .hr-find-list li.say { color: #9ca3af; }
    .hr-find-kind { flex: none; font-size: 0.75rem; }
    .hr-find-list li.eve { border-top: 1px solid #353b45; border-radius: 0 0 4px 4px; margin-top: 3px; }
    .hr-find-note { display: block; color: #7ddf9a; }
    .hr-find-note.no { color: #ffd166; }
    .hr-find-note:empty { display: none; }
</style>
@endpush
@push('javascript')
<script>
(function () {
    'use strict';
    var cfg = {!! json_encode($hrFind, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) !!};
    var ICONS = { character: 'fa-user', corporation: 'fa-building', alliance: 'fa-flag' };
    var count = 0;

    function say(key, name) {
        return cfg.words[key].split(':name').join(name === undefined ? '' : name);
    }

    function make(tag, cls, text) {
        var el = document.createElement(tag);
        if (cls) { el.className = cls; }
        if (text !== undefined) { el.textContent = text; }
        return el;
    }

    function attach(field) {
        var types = field.getAttribute('data-hr-find');
        var isList = field.tagName === 'TEXTAREA';
        var isId = field.type === 'number';
        var own = !isList && !isId;
        var id = 'hr-find-' + (++count);
        var box = make('div', 'hr-find' + (own ? '' : ' hr-find-bar'));
        var input = field;

        field.parentNode.insertBefore(box, field);
        if (own) {
            box.appendChild(field);
        } else {
            // It has no name, so the form never sends it.
            input = make('input', 'form-control');
            input.type = 'text';
            input.placeholder = say(isList ? 'add' : 'fill');
            input.setAttribute('aria-label', input.placeholder);
            input.maxLength = cfg.max;
            box.appendChild(make('i', 'fas fa-search'));
            box.appendChild(input);
        }

        var list = make('ul', 'hr-find-list');
        list.id = id;
        list.hidden = true;
        list.setAttribute('role', 'listbox');
        box.appendChild(list);

        var note = make('small', 'hr-find-note');
        note.setAttribute('aria-live', 'polite');
        (own ? box : field).insertAdjacentElement('afterend', note);

        input.autocomplete = 'off';
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', id);
        input.setAttribute('aria-expanded', 'false');

        var options = [];
        var at = -1;
        var asked = 0;
        var timer = null;

        function tell(text, bad) {
            note.textContent = text;
            note.classList.toggle('no', !!bad);
        }

        function close() {
            asked++;
            clearTimeout(timer);
            list.hidden = true;
            options = [];
            at = -1;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        }

        function open() {
            list.textContent = '';
            options = [];
            at = -1;
            input.removeAttribute('aria-activedescendant');
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }

        function line(text) {
            list.appendChild(make('li', 'say', text));
        }

        function option(li, act) {
            li.id = id + '-' + options.length;
            li.setAttribute('role', 'option');
            li.setAttribute('aria-selected', 'false');
            li.addEventListener('click', act);
            options.push({ li: li, act: act });
            list.appendChild(li);
        }

        function move(to) {
            if (!options.length) { return; }
            if (at >= 0) {
                options[at].li.classList.remove('on');
                options[at].li.setAttribute('aria-selected', 'false');
            }
            at = (to + options.length) % options.length;
            options[at].li.classList.add('on');
            options[at].li.setAttribute('aria-selected', 'true');
            options[at].li.scrollIntoView({ block: 'nearest' });
            input.setAttribute('aria-activedescendant', options[at].li.id);
        }

        function set(value) {
            field.value = value;
            field.dispatchEvent(new Event('input', { bubbles: true }));
            field.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function pick(who) {
            close();
            if (!isList) {
                quiet = true;
                set(isId ? String(who.id) : who.fill);
                quiet = false;
                if (isId) { input.value = ''; }
                tell(say('picked', who.name + (who.corporation ? ' (' + who.corporation + ')' : '')));
                return;
            }

            var lines = field.value.split(/\r\n|\r|\n/).map(function (l) { return l.trim(); }).filter(Boolean);
            var there = lines.some(function (l) {
                return l === String(who.id) || l.toLowerCase() === who.fill.toLowerCase();
            });
            input.value = '';
            input.focus();
            if (there) {
                tell(say('listed', who.name), true);
                return;
            }
            var next = lines.concat(who.fill).join('\n');
            // Only typing is held to the maxlength, not what a script writes.
            if (field.maxLength > 0 && next.length > field.maxLength) {
                tell(say('full'), true);
                return;
            }
            set(next);
            field.scrollTop = field.scrollHeight;
            tell(say('added', who.name));
        }

        function show(answer, typed, fromEve) {
            open();
            var exact = false;
            answer.results.forEach(function (who) {
                var li = make('li');
                li.appendChild(make('i', 'fas ' + ICONS[who.type]));
                var text = make('span', 'hr-find-who', who.name);
                var more = who.ticker ? '[' + who.ticker + ']' : who.corporation;
                if (more) {
                    text.appendChild(document.createTextNode(' '));
                    text.appendChild(make('small', '', more));
                }
                li.appendChild(text);
                li.appendChild(make('span', 'hr-find-kind', say(who.type)));
                option(li, function () { pick(who); });
                exact = exact || who.name.toLowerCase() === typed.toLowerCase();
            });
            if (answer.problem) {
                line(answer.problem);
            } else if (!answer.results.length) {
                line(fromEve ? say('eve_nobody', typed) : say('nobody'));
            }
            if (!fromEve && !exact) {
                var li = make('li', 'eve');
                li.appendChild(make('i', 'fas fa-satellite-dish'));
                li.appendChild(make('span', 'hr-find-who', say('look_up', typed)));
                li.appendChild(make('span', 'hr-find-kind', say('look_up_hint')));
                option(li, function () { ask(typed, true); });
            }
        }

        function ask(typed, inEve) {
            var mine = ++asked;
            if (inEve || list.hidden) {
                open();
                line(say('searching'));
            }
            fetch(cfg.url + '?q=' + encodeURIComponent(typed) + '&types=' + encodeURIComponent(types) + (inEve ? '&eve=1' : ''), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (r) {
                if (!r.ok) { throw new Error(r.status); }
                return r.json();
            }).then(function (answer) {
                if (mine === asked) { show(answer, typed, inEve); }
            }).catch(function () {
                if (mine === asked) { open(); line(say('failed')); }
            });
        }

        var quiet = false;
        input.addEventListener('input', function () {
            if (quiet) { return; }
            tell('');
            clearTimeout(timer);
            var typed = input.value.trim();
            // An ID, or u:42 for a SeAT account, is not a name to look for.
            if (typed.length < cfg.min || /^(u:)?\d+$/.test(typed)) {
                close();
                return;
            }
            timer = setTimeout(function () { ask(typed, false); }, 250);
        });

        input.addEventListener('keydown', function (e) {
            var isOpen = !list.hidden;
            if (e.key === 'ArrowDown' && isOpen) { e.preventDefault(); move(at + 1); }
            else if (e.key === 'ArrowUp' && isOpen) { e.preventDefault(); move(at < 0 ? -1 : at - 1); }
            else if (e.key === 'Escape' && isOpen) { e.preventDefault(); e.stopPropagation(); close(); }
            else if (e.key === 'Enter') {
                // Enter in a search of its own would send the whole form.
                if (!own || (isOpen && at >= 0)) { e.preventDefault(); }
                if (isOpen && at >= 0) { options[at].act(); }
                else if (isOpen && !own && options.length) { move(0); }
            }
        });

        // Keeps the focus where it is, so a click on the list does not close it.
        list.addEventListener('mousedown', function (e) { e.preventDefault(); });
        input.addEventListener('blur', close);
    }

    function start() {
        document.querySelectorAll('[data-hr-find]').forEach(attach);
    }

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
})();
</script>
@endpush
@endonce
