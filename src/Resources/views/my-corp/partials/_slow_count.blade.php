{{-- Takes $isk and $seconds. Runs while the mouse stays on it, and starts over
     when it leaves. A tap or Enter switches it on and off. --}}
<button type="button" class="mc-star" id="mc-star" data-isk="{{ round($isk) }}" data-seconds="{{ $seconds }}"
        data-says="{{ trans('hr-manager::my-corp.star_says', ['isk' => '#']) }}" aria-label="{{ trans('hr-manager::my-corp.star') }}">*</button>
@push('javascript')
<script>
    (function () {
        var star = document.getElementById('mc-star');
        var says = document.getElementById('mc-star-says');
        if (!star || !says) { return; }
        var isk = Number(star.dataset.isk);
        var lasts = Number(star.dataset.seconds) * 1000;
        // Once a second is calm enough for whoever asked for less motion.
        var every = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 1000 : 80;
        var since = 0;
        var timer = null;
        var mouse = false;

        function turn() {
            var part = Math.min(1, (Date.now() - since) / lasts);
            says.textContent = star.dataset.says.replace('#', Math.floor(isk * part).toLocaleString('en-US'));
            if (part === 1) {
                clearInterval(timer);
                timer = 0;
            }
        }
        function start() {
            if (timer !== null) { return; }
            since = Date.now();
            says.hidden = false;
            timer = setInterval(turn, every);
            turn();
        }
        function stop() {
            clearInterval(timer);
            timer = null;
            says.hidden = true;
        }

        star.addEventListener('pointerenter', function (e) {
            mouse = e.pointerType === 'mouse';
            if (mouse) { start(); }
        });
        star.addEventListener('pointerleave', function () {
            if (mouse) { stop(); }
            mouse = false;
        });
        star.addEventListener('click', function () {
            if (mouse) { return; }
            if (timer === null) { start(); } else { stop(); }
        });
    })();
</script>
@endpush
