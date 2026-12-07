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
        var stoppers = [];
        var modules = [];
        var engagedMs = 0;
        var visibleSince = null;
        var maxScroll = 0;
        var observer = null;
        var markers = [];
        var resizeObserver = null;
        var layoutHeight = 0;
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

        function onStop(fn) {
            if (typeof fn === 'function') {
                stoppers.push(fn);
            }
        }

        var core = { track: track, onFlush: onFlush, onStop: onStop, config: config };

        function runModule(fn) {
            try {
                fn(core);
            } catch (e) { /* a broken module must not break the others */ }
        }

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
            } else if (has('engagement') && visibleSince === null) {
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

        function layoutMarkers() {
            var height = doc.documentElement.scrollHeight;
            if (height === layoutHeight) {
                return;
            }
            layoutHeight = height;
            markers.forEach(function (marker, i) {
                marker.style.top = Math.max(0, Math.round(height * SCROLL_STEPS[i] / 100) - 1) + 'px';
            });
        }

        function setUpScrollDepth() {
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
                markers.push(el);
                byElement.set(el, pct);
            });
            layoutMarkers();
            markers.forEach(function (el) {
                doc.body.appendChild(el);
                observer.observe(el);
            });
            if (typeof env.ResizeObserver === 'function') {
                resizeObserver = new env.ResizeObserver(layoutMarkers);
                resizeObserver.observe(doc.documentElement);
            } else {
                win.addEventListener('load', layoutMarkers);
            }
        }

        function currentScroll() {
            // A page that fits the viewport right now counts as fully read.
            return doc.documentElement.scrollHeight <= win.innerHeight ? 100 : maxScroll;
        }

        function onPageHide() {
            pauseClock();
            flush();
        }

        function onPageShow() {
            if (active && has('engagement') && doc.visibilityState === 'visible' && visibleSince === null) {
                visibleSince = now();
            }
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
            win.addEventListener('pagehide', onPageHide);
            win.addEventListener('pageshow', onPageShow);
            modules.forEach(runModule);
        }

        function deactivate() {
            if (!active) {
                return;
            }
            active = false;
            doc.removeEventListener('click', onClick, { capture: true });
            doc.removeEventListener('visibilitychange', onVisibility);
            win.removeEventListener('pagehide', onPageHide);
            win.removeEventListener('pageshow', onPageShow);
            win.removeEventListener('load', layoutMarkers);
            if (observer) {
                observer.disconnect();
                observer = null;
            }
            if (resizeObserver) {
                resizeObserver.disconnect();
                resizeObserver = null;
            }
            stoppers.splice(0).forEach(function (fn) {
                try {
                    fn();
                } catch (e) { /* ignore */ }
            });
            flushers = [];
            layoutHeight = 0;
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
            var measure = has('engagement');
            var t = measure ? Math.round(engagedMs + (visibleSince !== null ? now() - visibleSince : 0)) : 0;
            var s = measure ? currentScroll() : 0;
            var sent = events.splice(0);
            // Without the engagement module the signature stays constant: the first
            // beacon marks the view as measured, later ones only carry events.
            var signature = measure ? t + ':' + s : '';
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
            if (measure) {
                payload.t = t;
                payload.s = s;
            } else {
                delete payload.t;
                delete payload.s;
            }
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
            try {
                dispatch(command);
            } catch (e) { /* one failing command must not stop the queue */ }
        }

        function dispatch(command) {
            if (!command || typeof command[0] !== 'string') {
                return;
            }
            switch (command[0]) {
                case 'track':
                    track(command[1], command[2]);
                    break;
                case 'use':
                    if (typeof command[1] === 'function') {
                        modules.push(command[1]);
                        if (active) {
                            runModule(command[1]);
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

    function boot(document, window, navigator) {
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
            IntersectionObserver: window.IntersectionObserver,
            ResizeObserver: window.ResizeObserver
        }, config);
        function run() {
            core.start();
            // Page code may have replaced the array between boot and idle: replay both.
            var current = window.dmAnalytics;
            var pending = Array.isArray(queue) ? queue.slice() : [];
            if (Array.isArray(current) && current !== queue) {
                pending = pending.concat(current);
            }
            window.dmAnalytics = { push: core.push };
            pending.forEach(function (command) {
                core.push(command);
            });
        }
        if (typeof window.requestIdleCallback === 'function') {
            window.requestIdleCallback(run);
        } else {
            window.setTimeout(run, 1);
        }
    }

    if (typeof module === 'object' && module.exports) {
        module.exports = { createCore: createCore, isSlug: isSlug, boot: boot };
    }
    if (typeof document !== 'undefined' && typeof window !== 'undefined') {
        boot(document, window, navigator);
    }
}());
