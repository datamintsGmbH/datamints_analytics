/*
 * datamints/analytics - optional engagement and event tracking.
 * No cookies, no storage. Nothing is measured before consent (see createCore).
 */
(function () {
    'use strict';

    var SLUG = /^[a-z0-9-]{1,40}$/;
    var MAX_EVENTS = 20;
    var SCROLL_STEPS = [25, 50, 75, 100];

    function isSlug(value) {
        return typeof value === 'string' && SLUG.test(value);
    }

    /**
     * env: { document, window, navigator, performance, fetch, Blob, IntersectionObserver }
     * config: { endpoint, pageId, languageId, modules: string[], manual: bool }
     */
    function createCore(env, config) {
        var doc = env.document;
        var win = env.window;
        var active = false;
        var started = false;
        var events = [];
        var flushers = [];
        var pendingModules = [];
        var engagedMs = 0;
        var visibleSince = null;
        var maxScroll = 0;
        var observer = null;
        var markers = [];
        var lastSent = null;

        function has(module) {
            return config.modules.indexOf(module) !== -1;
        }

        function now() {
            return env.performance.now();
        }

        function track(category, name) {
            if (!active || events.length >= MAX_EVENTS || !isSlug(category) || !isSlug(name)) {
                return;
            }
            events.push([category, name]);
        }

        function onFlush(fn) {
            if (typeof fn === 'function') {
                flushers.push(fn);
            }
        }

        var core = { track: track, onFlush: onFlush, config: config };

        function pauseClock() {
            if (visibleSince !== null) {
                engagedMs += now() - visibleSince;
                visibleSince = null;
            }
        }

        function onVisibility() {
            if (doc.visibilityState === 'hidden') {
                pauseClock();
                flush();
            } else if (visibleSince === null) {
                visibleSince = now();
            }
        }

        function onClick(event) {
            var target = event.target;
            var el = target && typeof target.closest === 'function' ? target.closest('[data-analytics-event]') : null;
            if (!el) {
                return;
            }
            track(el.getAttribute('data-analytics-category') || 'default', el.getAttribute('data-analytics-event'));
        }

        function setUpScrollDepth() {
            var height = doc.documentElement.scrollHeight;
            if (height <= win.innerHeight) {
                maxScroll = 100;
                return;
            }
            if (typeof env.IntersectionObserver !== 'function') {
                return;
            }
            var byElement = new Map();
            observer = new env.IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    var pct = byElement.get(entry.target);
                    if (entry.isIntersecting && pct > maxScroll) {
                        maxScroll = pct;
                    }
                });
            });
            SCROLL_STEPS.forEach(function (pct) {
                var el = doc.createElement('div');
                el.setAttribute('aria-hidden', 'true');
                el.style.cssText = 'position:absolute;left:0;width:1px;height:1px;pointer-events:none;';
                el.style.top = Math.max(0, Math.round(height * pct / 100) - 1) + 'px';
                doc.body.appendChild(el);
                markers.push(el);
                byElement.set(el, pct);
                observer.observe(el);
            });
        }

        function activate() {
            if (active) {
                return;
            }
            active = true;
            if (has('engagement')) {
                if (doc.visibilityState === 'visible') {
                    visibleSince = now();
                }
                setUpScrollDepth();
            }
            if (has('events')) {
                doc.addEventListener('click', onClick, { passive: true, capture: true });
            }
            doc.addEventListener('visibilitychange', onVisibility);
            win.addEventListener('pagehide', flush);
            pendingModules.splice(0).forEach(function (fn) {
                fn(core);
            });
        }

        function deactivate() {
            if (!active) {
                return;
            }
            active = false;
            doc.removeEventListener('click', onClick, { capture: true });
            doc.removeEventListener('visibilitychange', onVisibility);
            win.removeEventListener('pagehide', flush);
            if (observer) {
                observer.disconnect();
                observer = null;
            }
            markers.splice(0).forEach(function (el) {
                el.remove();
            });
            events = [];
            engagedMs = 0;
            visibleSince = null;
            maxScroll = 0;
            lastSent = null;
        }

        function send(json) {
            var nav = env.navigator;
            try {
                if (nav && typeof nav.sendBeacon === 'function'
                    && nav.sendBeacon(config.endpoint, new env.Blob([json], { type: 'text/plain' }))) {
                    return;
                }
                if (typeof env.fetch === 'function') {
                    env.fetch(config.endpoint, {
                        method: 'POST',
                        body: json,
                        keepalive: true,
                        credentials: 'omit',
                        headers: { 'Content-Type': 'text/plain' }
                    });
                }
            } catch (e) { /* tracking must never break the page */ }
        }

        function flush() {
            if (!active) {
                return;
            }
            var t = Math.round(engagedMs + (visibleSince !== null ? now() - visibleSince : 0));
            var sent = events.splice(0);
            var signature = t + ':' + maxScroll;
            if (!sent.length && signature === lastSent) {
                return;
            }
            lastSent = signature;
            var payload = {};
            flushers.forEach(function (fn) {
                try {
                    var extra = fn();
                    if (extra && typeof extra === 'object') {
                        Object.assign(payload, extra);
                    }
                } catch (e) { /* a broken module must not block the beacon */ }
            });
            payload.p = config.pageId;
            payload.l = config.languageId;
            payload.t = t;
            payload.s = maxScroll;
            payload.d = Math.round(now());
            payload.e = sent;
            send(JSON.stringify(payload));
        }

        function setConsent(granted) {
            if (granted) {
                activate();
            } else {
                deactivate();
            }
        }

        function push(command) {
            if (!command || typeof command[0] !== 'string') {
                return;
            }
            switch (command[0]) {
                case 'track':
                    track(command[1], command[2]);
                    break;
                case 'use':
                    if (typeof command[1] === 'function') {
                        if (active) {
                            command[1](core);
                        } else {
                            pendingModules.push(command[1]);
                        }
                    }
                    break;
                case 'consent':
                    setConsent(command[1] === true);
                    break;
            }
        }

        function start() {
            if (started) {
                return;
            }
            started = true;
            if (!config.manual) {
                activate();
            }
        }

        return { push: push, start: start, track: track, onFlush: onFlush, config: config, flush: flush };
    }

    function boot() {
        var script = document.currentScript || document.getElementById('dm-analytics');
        if (!script) {
            return;
        }
        var queue = window.dmAnalytics;
        var config = {
            endpoint: script.getAttribute('data-endpoint') || '',
            pageId: parseInt(script.getAttribute('data-page-id'), 10) || 0,
            languageId: parseInt(script.getAttribute('data-language-id'), 10) || 0,
            modules: (script.getAttribute('data-modules') || '').split(','),
            manual: script.getAttribute('data-consent') === 'manual'
        };
        if (!config.endpoint || !config.pageId) {
            return;
        }
        var core = createCore({
            document: document,
            window: window,
            navigator: navigator,
            performance: window.performance,
            fetch: window.fetch ? window.fetch.bind(window) : undefined,
            Blob: window.Blob,
            IntersectionObserver: window.IntersectionObserver
        }, config);
        function run() {
            core.start();
            var pending = Array.isArray(queue) ? queue : [];
            window.dmAnalytics = { push: core.push };
            pending.forEach(core.push);
        }
        if (typeof window.requestIdleCallback === 'function') {
            window.requestIdleCallback(run);
        } else {
            setTimeout(run, 1);
        }
    }

    if (typeof module === 'object' && module.exports) {
        module.exports = { createCore: createCore, isSlug: isSlug };
    }
    if (typeof document !== 'undefined' && typeof window !== 'undefined') {
        boot();
    }
}());
