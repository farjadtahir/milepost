@php($percent = $data['percentage'])
<div
    {{ $attributes->class(['milepost-progress']) }}
    data-milepost-progress
    data-status="{{ $data['status'] }}"
    @if ($url) data-url="{{ $url }}" data-interval="{{ $interval }}" @endif
    @if ($channel) data-channel="{{ $channel }}" @endif
>
    <div class="milepost-progress__header">
        <span class="milepost-progress__name" data-milepost-name>{{ $data['name'] }}</span>
        <span class="milepost-progress__percent" data-milepost-percent>{{ $percent === null ? '' : rtrim(rtrim(number_format($percent, 1, '.', ''), '0'), '.').'%' }}</span>
    </div>
    <div
        class="milepost-progress__track"
        role="progressbar"
        aria-valuemin="0"
        aria-valuemax="100"
        @if ($percent !== null) aria-valuenow="{{ $percent }}" @endif
        aria-label="{{ $data['name'] }}"
        data-milepost-track
    >
        <div
            class="milepost-progress__bar{{ $percent === null && ! $data['finished'] ? ' is-indeterminate' : '' }}"
            style="width: {{ $percent === null ? ($data['finished'] ? 100 : 40) : $percent }}%"
            data-milepost-bar
        ></div>
    </div>
    @if ($meta)
        <div class="milepost-progress__meta" data-milepost-meta aria-live="polite">{{ $metaText }}</div>
    @endif
</div>

@once
    <style>
        .milepost-progress { font: inherit; }
        .milepost-progress__header { display: flex; justify-content: space-between; gap: 1rem; margin-bottom: .35rem; }
        .milepost-progress__track { height: .6rem; border-radius: 999px; background: rgba(127, 127, 127, .25); overflow: hidden; }
        .milepost-progress__bar { height: 100%; border-radius: 999px; background: #4f46e5; transition: width .4s ease; }
        .milepost-progress[data-status="completed"] .milepost-progress__bar { background: #16a34a; }
        .milepost-progress[data-status="failed"] .milepost-progress__bar { background: #dc2626; }
        .milepost-progress[data-status="cancelled"] .milepost-progress__bar,
        .milepost-progress[data-status="stalled"] .milepost-progress__bar,
        .milepost-progress[data-status="paused"] .milepost-progress__bar { background: #d97706; }
        .milepost-progress__bar.is-indeterminate { animation: milepost-slide 1.4s ease-in-out infinite alternate; }
        .milepost-progress__meta { margin-top: .35rem; font-size: .85em; opacity: .75; }
        @keyframes milepost-slide { from { margin-left: 0; } to { margin-left: 60%; } }
    </style>
    <script>
        (function () {
            function meta(d) {
                var handled = d.processed + d.failed + d.skipped;
                var text = d.status.charAt(0).toUpperCase() + d.status.slice(1) + ': ';
                text += d.total === null ? handled + ' handled' : handled + ' of ' + d.total;
                if (d.failed > 0) { text += ', ' + d.failed + ' failed'; }
                if (d.skipped > 0) { text += ', ' + d.skipped + ' skipped'; }
                if (d.seconds_remaining !== null && d.seconds_remaining !== undefined) {
                    var s = d.seconds_remaining;
                    text += ', about ' + (s >= 60 ? Math.floor(s / 60) + 'm ' + (s % 60) + 's' : s + 's') + ' left';
                }
                return text;
            }

            function apply(root, d) {
                var bar = root.querySelector('[data-milepost-bar]');
                var track = root.querySelector('[data-milepost-track]');
                var percent = root.querySelector('[data-milepost-percent]');
                var line = root.querySelector('[data-milepost-meta]');
                var value = d.percentage;

                root.setAttribute('data-status', d.status);

                if (value === null || value === undefined) {
                    bar.style.width = d.finished ? '100%' : '40%';
                    bar.classList.toggle('is-indeterminate', !d.finished);
                    track.removeAttribute('aria-valuenow');
                    percent.textContent = '';
                } else {
                    bar.style.width = value + '%';
                    bar.classList.remove('is-indeterminate');
                    track.setAttribute('aria-valuenow', value);
                    percent.textContent = (Math.round(value * 10) / 10) + '%';
                }

                if (line) { line.textContent = meta(d); }
            }

            function boot(root) {
                if (root.getAttribute('data-milepost-booted')) { return; }
                root.setAttribute('data-milepost-booted', '1');

                var url = root.getAttribute('data-url');
                var channel = root.getAttribute('data-channel');

                if (channel && window.Echo) {
                    window.Echo.private(channel).listen('.milepost.run.updated', function (d) { apply(root, d); });
                    return;
                }

                if (!url) { return; }

                var interval = parseInt(root.getAttribute('data-interval'), 10) || 2000;

                function tick() {
                    fetch(url, { headers: { Accept: 'application/json' } })
                        .then(function (response) {
                            if (response.status === 403 || response.status === 404) { return 'stop'; }
                            return response.ok ? response.json() : null;
                        })
                        .then(function (body) {
                            if (body === 'stop') { return; }
                            if (body && body.data) {
                                apply(root, body.data);
                                if (body.data.finished) { return; }
                            }
                            setTimeout(tick, interval);
                        })
                        .catch(function () { setTimeout(tick, interval * 2); });
                }

                setTimeout(tick, interval);
            }

            function scan() {
                document.querySelectorAll('[data-milepost-progress]').forEach(boot);
            }

            window.milepostScan = scan;

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', scan);
            } else {
                scan();
            }

            ['livewire:navigated', 'turbo:load'].forEach(function (name) {
                document.addEventListener(name, scan);
            });
        })();
    </script>
@endonce
