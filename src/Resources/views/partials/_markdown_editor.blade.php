{{--
    Formatting buttons for a textarea with Markdown in it. Include it right
    above the textarea, which takes the class hr-md-editor.

    $target      id of the textarea
    $preview     route for a text that goes through MemberText: a preview instead
                 of the centre button, since HTML is stripped there and Markdown
                 has no centring of its own. The page needs the My Corp styles.
--}}
@once
<style>
    .hr-md-toolbar {
        display: flex;
        flex-wrap: wrap;
        gap: 4px;
        margin-bottom: 4px;
        padding: 6px;
        background: rgba(255,255,255,0.03);
        border: 1px solid rgba(255,255,255,0.08);
        border-radius: 4px 4px 0 0;
        border-bottom: none;
    }
    .hr-md-toolbar button {
        background: rgba(255,255,255,0.05);
        border: 1px solid rgba(255,255,255,0.08);
        color: #c9d1d9;
        padding: 4px 10px;
        border-radius: 3px;
        font-size: 0.85rem;
        cursor: pointer;
        transition: background 0.1s;
        min-width: 32px;
    }
    .hr-md-toolbar button:hover {
        background: rgba(102, 126, 234, 0.2);
        border-color: rgba(102, 126, 234, 0.4);
    }
    .hr-md-toolbar button:disabled { opacity: 0.4; cursor: default; }
    .hr-md-toolbar .hr-md-sep {
        width: 1px;
        background: rgba(255,255,255,0.08);
        margin: 2px 4px;
    }
    .hr-md-toolbar .hr-md-hint {
        margin-left: auto;
        font-size: 0.78rem;
        color: var(--hr-text-muted, #8b95a5);
        align-self: center;
    }
    .hr-md-toolbar .hr-md-preview { margin-left: auto; }
    .hr-md-toolbar .hr-md-hint + .hr-md-preview { margin-left: 8px; }
    .hr-md-shown { min-height: 120px; padding: 14px 16px; border: 1px solid rgba(255,255,255,0.08); border-radius: 0 0 4px 4px; }
    textarea.hr-md-editor {
        border-radius: 0 0 4px 4px !important;
        font-family: 'Consolas', 'Monaco', monospace !important;
        font-size: 0.92rem !important;
    }
</style>
@endonce

<div class="hr-md-toolbar" data-target="{{ $target }}">
    <button type="button" data-action="bold" title="Bold (Ctrl+B)"><strong>B</strong></button>
    <button type="button" data-action="italic" title="Italic (Ctrl+I)"><em>I</em></button>
    <span class="hr-md-sep"></span>
    <button type="button" data-action="h1" title="Heading 1">H1</button>
    <button type="button" data-action="h2" title="Heading 2">H2</button>
    <button type="button" data-action="h3" title="Heading 3">H3</button>
    <span class="hr-md-sep"></span>
    <button type="button" data-action="ul" title="Bullet list"><i class="fas fa-list-ul"></i></button>
    <button type="button" data-action="ol" title="Numbered list"><i class="fas fa-list-ol"></i></button>
    <button type="button" data-action="quote" title="Blockquote"><i class="fas fa-quote-right"></i></button>
    <span class="hr-md-sep"></span>
    <button type="button" data-action="link" title="Insert link"><i class="fas fa-link"></i></button>
    @if(empty($preview))
        <button type="button" data-action="center" title="Centre text"><i class="fas fa-align-center"></i></button>
    @endif
    <button type="button" data-action="hr" title="Horizontal divider">&mdash;</button>
    @if(empty($preview))
        <span class="hr-md-hint">Markdown supported. Preview by saving + opening the landing page.</span>
    @else
        <span class="hr-md-hint">{{ trans('hr-manager::editor.hint') }}</span>
        <button type="button" class="hr-md-preview" aria-pressed="false" data-url="{{ $preview }}" data-write="{{ trans('hr-manager::editor.write') }}" data-failed="{{ trans('hr-manager::editor.preview_failed') }}"><i class="fas fa-eye"></i> <span>{{ trans('hr-manager::editor.preview') }}</span></button>
    @endif
</div>

@once
<script>
(function () {
    // What goes in front of a line, and what may be there already.
    const LINES = {
        h1: ['# ', /^#{1,6}\s+/],
        h2: ['## ', /^#{1,6}\s+/],
        h3: ['### ', /^#{1,6}\s+/],
        ul: ['- ', /^(?:[-*+]|\d+[.)])\s+/],
        ol: ['1. ', /^(?:[-*+]|\d+[.)])\s+/],
        quote: ['> ', /^>\s?/],
    };
    const EXAMPLES = { h1: 'Heading', h2: 'Heading', h3: 'Heading', ul: 'Item', ol: 'Item', quote: 'Quote' };

    // Typed in rather than set, so Ctrl+Z takes it back.
    function put(textarea, start, end, text) {
        textarea.focus();
        textarea.setSelectionRange(start, end);
        if (!document.execCommand('insertText', false, text)) {
            textarea.setRangeText(text, start, end, 'end');
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }

    // Pressed again, a button takes off what it put on.
    function markLines(text, action) {
        const [mark, known] = LINES[action];
        const bare = text.split('\n').map(line => line.replace(known, ''));
        let n = 0;
        const marked = bare
            .map(line => line.trim() === '' && action !== 'quote' ? line : (action === 'ol' ? (++n) + '. ' : mark) + line)
            .join('\n');

        return marked === text ? bare.join('\n') : marked;
    }

    function markAround(textarea, start, end, mark, example) {
        const value = textarea.value;
        // A mark with a space on its inner side is no mark in Markdown.
        while (start < end && /\s/.test(value[start])) { start++; }
        while (end > start && /\s/.test(value[end - 1])) { end--; }

        const selection = value.substring(start, end);
        const before = value.substring(0, start).match(/\**$/)[0].length;
        const after = value.substring(end).match(/^\**/)[0].length;
        const stars = Math.min(before, after);
        // One star is italic, two are bold, three are both.
        if (selection !== '' && (mark === '**' ? stars >= 2 : stars % 2 === 1)) {
            put(textarea, start - mark.length, end + mark.length, selection);
            textarea.setSelectionRange(start - mark.length, end - mark.length);
            return;
        }

        const text = selection || example;
        put(textarea, start, end, mark + text + mark);
        textarea.setSelectionRange(start + mark.length, start + mark.length + text.length);
    }

    function applyAction(textarea, action) {
        const value = textarea.value;
        let start = textarea.selectionStart;
        let end = textarea.selectionEnd;

        if (LINES[action]) {
            if (end > start && value[end - 1] === '\n') { end--; }
            start = start === 0 ? 0 : value.lastIndexOf('\n', start - 1) + 1;
            end = value.indexOf('\n', end) === -1 ? value.length : value.indexOf('\n', end);
            const lines = value.substring(start, end);
            const text = markLines(lines.trim() === '' ? EXAMPLES[action] : lines, action);
            put(textarea, start, end, text);
            textarea.setSelectionRange(start, start + text.length);
            return;
        }

        const selection = value.substring(start, end);
        switch (action) {
            case 'bold':
                markAround(textarea, start, end, '**', 'bold text');
                break;
            case 'italic':
                markAround(textarea, start, end, '*', 'italic text');
                break;
            case 'link': {
                const url = prompt('Link URL:', 'https://');
                if (!url) return;
                const text = selection || prompt('Link text:', '') || 'link';
                put(textarea, start, end, '[' + text + '](' + url + ')');
                break;
            }
            case 'center': {
                // Markdown has no centring, but the recruitment page keeps HTML.
                const text = selection || 'centered text';
                put(textarea, start, end, '<center>' + text + '</center>');
                textarea.setSelectionRange(start + 8, start + 8 + text.length);
                break;
            }
            case 'hr':
                put(textarea, end, end, (end > 0 && value[end - 1] !== '\n' ? '\n' : '') + '\n---\n\n');
                break;
        }
    }

    // The server renders it, so it is exactly what members will read.
    function bindPreview(toolbar, textarea) {
        const button = toolbar.querySelector('.hr-md-preview');
        if (!button) return;
        const label = button.querySelector('span');
        const preview = label.textContent;
        const box = document.createElement('div');
        box.className = 'hr-md-shown mc-message';
        box.style.display = 'none';
        textarea.insertAdjacentElement('afterend', box);

        function show(on) {
            box.style.display = on ? '' : 'none';
            textarea.style.display = on ? 'none' : '';
            label.textContent = on ? button.dataset.write : preview;
            button.setAttribute('aria-pressed', on ? 'true' : 'false');
            toolbar.querySelectorAll('button[data-action]').forEach(b => { b.disabled = on; });
        }

        button.addEventListener('click', async () => {
            if (box.style.display === '') {
                show(false);
                textarea.focus();
                return;
            }
            if (textarea.value.trim() === '') {
                textarea.focus();
                return;
            }
            button.disabled = true;
            try {
                const answer = await fetch(button.dataset.url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': textarea.form.querySelector('[name="_token"]').value },
                    body: new URLSearchParams({ text: textarea.value }),
                });
                if (!answer.ok) throw new Error(answer.status);
                box.innerHTML = (await answer.json()).html;
            } catch (e) {
                box.textContent = button.dataset.failed;
            }
            button.disabled = false;
            show(true);
        });
    }

    function bindToolbar(toolbar) {
        const targetId = toolbar.getAttribute('data-target');
        const textarea = document.getElementById(targetId);
        if (!textarea) return;

        toolbar.querySelectorAll('button[data-action]').forEach(btn => {
            btn.addEventListener('click', e => {
                e.preventDefault();
                applyAction(textarea, btn.getAttribute('data-action'));
            });
        });

        bindPreview(toolbar, textarea);

        // Keyboard shortcuts: Ctrl/Cmd + B / I
        textarea.addEventListener('keydown', e => {
            const ctrl = e.ctrlKey || e.metaKey;
            if (!ctrl) return;
            if (e.key === 'b' || e.key === 'B') {
                e.preventDefault();
                applyAction(textarea, 'bold');
            } else if (e.key === 'i' || e.key === 'I') {
                e.preventDefault();
                applyAction(textarea, 'italic');
            }
        });
    }

    function init() {
        document.querySelectorAll('.hr-md-toolbar').forEach(bindToolbar);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
</script>
@endonce
