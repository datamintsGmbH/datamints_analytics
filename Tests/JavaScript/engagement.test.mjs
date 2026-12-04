import test from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { createCore, isSlug, boot } = require('../../Resources/Public/JavaScript/Frontend/engagement.js');

function makeEnv(options = {}) {
    const listeners = [];
    const target = (name) => ({
        addEventListener(type, fn, opts) { listeners.push({ target: name, type, fn, opts }); },
        removeEventListener(type, fn) {
            const i = listeners.findIndex((l) => l.target === name && l.type === type && l.fn === fn);
            if (i >= 0) listeners.splice(i, 1);
        },
    });
    const beacons = [];
    const observers = [];
    const appended = [];
    const document = {
        ...target('document'),
        visibilityState: 'visible',
        documentElement: { scrollHeight: 4000 },
        body: {
            appendChild(el) { appended.push(el); el.parentNode = this; },
            removeChild(el) { appended.splice(appended.indexOf(el), 1); },
        },
        createElement() { return { style: {}, setAttribute() {}, remove() { const i = appended.indexOf(this); if (i >= 0) appended.splice(i, 1); } }; },
    };
    const window = { ...target('window'), innerHeight: 1000 };
    const clock = { now: 1000 };
    const env = {
        document,
        window,
        navigator: { sendBeacon(url, blob) { beacons.push({ url, blob }); return true; } },
        performance: { now: () => clock.now },
        Blob,
        IntersectionObserver: class {
            constructor(cb) { this.cb = cb; this.targets = []; this.disconnected = false; observers.push(this); }
            observe(el) { this.targets.push(el); }
            disconnect() { this.disconnected = true; }
        },
        ...options,
    };
    const config = { endpoint: '/_analytics/collect', pageId: 12, languageId: 3, modules: ['engagement', 'events'], manual: false };
    return {
        env, config, listeners, beacons, observers, appended, clock, document, window,
        fire(targetName, type, event = {}) {
            listeners.filter((l) => l.target === targetName && l.type === type).forEach((l) => l.fn(event));
        },
        async body(i = beacons.length - 1) { return JSON.parse(await beacons[i].blob.text()); },
    };
}

test('isSlugRejectsInvalid', () => {
    assert.equal(isSlug('download'), true);
    assert.equal(isSlug('a-b-9'), true);
    assert.equal(isSlug('x'.repeat(40)), true);
    for (const bad of ['', 'UPPER', 'with space', 'a_b', 'x'.repeat(41), 'a\n', 5, null, undefined, {}]) {
        assert.equal(isSlug(bad), false, JSON.stringify(bad));
    }
});

test('manualModeDoesNothingBeforeConsent', () => {
    const h = makeEnv();
    h.config.manual = true;
    const core = createCore(h.env, h.config);
    core.start();
    assert.equal(h.listeners.length, 0);
    assert.equal(h.observers.length, 0);
    assert.equal(h.appended.length, 0);
    h.fire('window', 'pagehide');
    assert.equal(h.beacons.length, 0);
});

test('trackBeforeConsentIsDropped', async () => {
    const h = makeEnv();
    h.config.manual = true;
    const core = createCore(h.env, h.config);
    core.start();
    core.push(['track', 'download', 'brochure']);
    core.push(['consent', true]);
    h.fire('window', 'pagehide');
    const body = await h.body();
    assert.deepEqual(body.e, []);
});

test('sendsBeaconOnPagehideAfterConsent', async () => {
    const h = makeEnv();
    h.config.manual = true;
    const core = createCore(h.env, h.config);
    core.start();
    core.push(['consent', true]);
    h.clock.now = 6000;
    core.push(['track', 'download', 'brochure']);
    h.observers[0].cb([{ isIntersecting: true, target: h.observers[0].targets[1] }]);
    h.fire('window', 'pagehide');
    assert.equal(h.beacons.length, 1);
    assert.equal(h.beacons[0].url, '/_analytics/collect');
    assert.equal(h.beacons[0].blob.type, 'text/plain');
    const body = await h.body();
    assert.equal(body.p, 12);
    assert.equal(body.l, 3);
    assert.equal(body.t, 5000);
    assert.equal(body.s, 50);
    assert.equal(body.d, 6000);
    assert.deepEqual(body.e, [['download', 'brochure']]);
});

test('activeTimeCountsOnlyWhileVisibleAndDIsTimeSinceNavigation', async () => {
    const h = makeEnv();
    const core = createCore(h.env, h.config);
    core.start();
    h.clock.now = 3000; // 2 s visible
    h.document.visibilityState = 'hidden';
    h.fire('document', 'visibilitychange');
    h.clock.now = 13000; // 10 s hidden
    h.document.visibilityState = 'visible';
    h.fire('document', 'visibilitychange');
    h.clock.now = 14000; // 1 s visible
    h.fire('window', 'pagehide');
    const first = await h.body(0);
    assert.equal(first.t, 2000);
    assert.equal(first.d, 3000);
    const last = await h.body();
    assert.equal(last.t, 3000);
    assert.equal(last.d, 14000);
});

test('shortPageCountsAsFullyScrolled', async () => {
    const h = makeEnv();
    h.document.documentElement.scrollHeight = 800;
    const core = createCore(h.env, h.config);
    core.start();
    h.fire('window', 'pagehide');
    assert.equal((await h.body()).s, 100);
});

test('clickOnAnnotatedElementIsTracked', async () => {
    const h = makeEnv();
    const core = createCore(h.env, h.config);
    core.start();
    const attrs = { 'data-analytics-event': 'signup', 'data-analytics-category': 'cta' };
    const el = { getAttribute: (n) => attrs[n] ?? null };
    h.fire('document', 'click', { target: { closest: () => el } });
    const bad = { getAttribute: (n) => ({ 'data-analytics-event': 'BAD NAME' })[n] ?? null };
    h.fire('document', 'click', { target: { closest: () => bad } });
    h.fire('document', 'click', { target: { closest: () => null } });
    const click = h.listeners.find((l) => l.type === 'click');
    assert.equal(click.opts.passive, true);
    h.fire('window', 'pagehide');
    assert.deepEqual((await h.body()).e, [['cta', 'signup']]);
});

test('revokedConsentSendsNothing', () => {
    const h = makeEnv();
    h.config.manual = true;
    const core = createCore(h.env, h.config);
    core.start();
    core.push(['consent', true]);
    core.push(['track', 'download', 'brochure']);
    core.push(['consent', false]);
    assert.equal(h.listeners.length, 0);
    assert.ok(h.observers.every((o) => o.disconnected));
    assert.equal(h.appended.length, 0);
    h.fire('window', 'pagehide');
    h.fire('document', 'visibilitychange');
    assert.equal(h.beacons.length, 0);
    core.push(['track', 'download', 'brochure']);
    core.push(['consent', true]);
    h.fire('window', 'pagehide');
    return h.body().then((b) => assert.deepEqual(b.e, []));
});

test('eventsAreSentOnlyOnce', async () => {
    const h = makeEnv();
    const core = createCore(h.env, h.config);
    core.start();
    core.push(['track', 'download', 'brochure']);
    h.fire('window', 'pagehide');
    h.clock.now = 5000;
    core.push(['track', 'download', 'second']);
    h.fire('window', 'pagehide');
    assert.deepEqual((await h.body(0)).e, [['download', 'brochure']]);
    assert.deepEqual((await h.body(1)).e, [['download', 'second']]);
});

test('useRegistersCustomModuleContributingToFlush', async () => {
    const h = makeEnv();
    h.config.manual = true;
    const core = createCore(h.env, h.config);
    core.start();
    let received = null;
    core.push(['use', (c) => {
        received = c;
        c.onFlush(() => ({ x: 7, p: 999 }));
    }]);
    assert.equal(received, null, 'modules start only after consent');
    core.push(['consent', true]);
    assert.equal(typeof received.track, 'function');
    assert.equal(typeof received.onFlush, 'function');
    assert.equal(received.config.pageId, 12);
    h.fire('window', 'pagehide');
    const body = await h.body();
    assert.equal(body.x, 7);
    assert.equal(body.p, 12, 'core keys cannot be overridden');
});

test('fallsBackToFetchKeepaliveWithoutSendBeacon', () => {
    const calls = [];
    const h = makeEnv({ navigator: {}, fetch: (url, opts) => { calls.push({ url, opts }); return Promise.resolve(); } });
    const core = createCore(h.env, h.config);
    core.start();
    h.fire('window', 'pagehide');
    assert.equal(calls.length, 1);
    assert.equal(calls[0].opts.method, 'POST');
    assert.equal(calls[0].opts.keepalive, true);
    assert.equal(calls[0].opts.credentials, 'omit');
});

test('degradesWithoutIntersectionObserver', async () => {
    const h = makeEnv({ IntersectionObserver: undefined });
    const core = createCore(h.env, h.config);
    assert.doesNotThrow(() => core.start());
    h.fire('window', 'pagehide');
    assert.equal((await h.body()).s, 0);
});

test('modulesSettingLimitsFeatures', () => {
    const h = makeEnv();
    h.config.modules = ['events'];
    createCore(h.env, h.config).start();
    assert.equal(h.observers.length, 0);
    assert.ok(h.listeners.some((l) => l.type === 'click'));
});

test('throwingModuleDoesNotBreakQueue', async () => {
    const h = makeEnv();
    h.config.manual = true;
    const core = createCore(h.env, h.config);
    core.start();
    let okRan = false;
    [
        ['use', () => { throw new Error('boom'); }],
        ['use', () => { okRan = true; }],
        ['consent', true],
        ['track', 'a', 'b'],
    ].forEach((c) => core.push(c));
    assert.equal(okRan, true);
    h.fire('window', 'pagehide');
    assert.deepEqual((await h.body()).e, [['a', 'b']]);
});

test('commandsQueuedBetweenBootAndIdleAreProcessed', async () => {
    const h = makeEnv();
    const attrs = { 'data-endpoint': '/_analytics/collect', 'data-page-id': '12', 'data-language-id': '0', 'data-modules': 'engagement,events', 'data-consent': 'manual' };
    const script = { getAttribute: (n) => attrs[n] ?? null };
    const idle = [];
    h.window.dmAnalytics = [['track', 'x', 'before-boot']];
    h.window.performance = h.env.performance;
    h.window.Blob = Blob;
    h.window.IntersectionObserver = h.env.IntersectionObserver;
    h.window.requestIdleCallback = (cb) => idle.push(cb);
    const doc = { ...h.document, currentScript: script };
    boot(doc, h.window, h.env.navigator);
    // page code replaces the array after boot but before idle
    h.window.dmAnalytics = h.window.dmAnalytics || [];
    h.window.dmAnalytics = [];
    h.window.dmAnalytics.push(['consent', true]);
    h.window.dmAnalytics.push(['track', 'a', 'b']);
    assert.equal(idle.length, 1);
    idle[0]();
    assert.equal(typeof h.window.dmAnalytics.push, 'function');
    h.fire('window', 'pagehide');
    assert.deepEqual((await h.body()).e, [['a', 'b']]);
});

test('markersFollowDocumentGrowth', async () => {
    class RO {
        constructor(cb) { this.cb = cb; RO.last = this; this.disconnected = false; }
        observe(el) { this.el = el; }
        disconnect() { this.disconnected = true; }
    }
    const h = makeEnv({ ResizeObserver: RO });
    h.document.documentElement.scrollHeight = 800; // fits the viewport at idle
    const core = createCore(h.env, h.config);
    core.start();
    assert.equal(h.appended[1].style.top, '399px');
    h.document.documentElement.scrollHeight = 8000; // content grew
    RO.last.cb();
    assert.equal(h.appended[0].style.top, '1999px');
    assert.equal(h.appended[3].style.top, '7999px');
    h.fire('window', 'pagehide');
    assert.equal((await h.body()).s, 0, 'no longer fits the viewport');
    core.push(['consent', false]);
    assert.equal(RO.last.disconnected, true);
});

test('markersFallBackToLoadEventWithoutResizeObserver', () => {
    const h = makeEnv();
    createCore(h.env, h.config).start();
    h.document.documentElement.scrollHeight = 2000;
    h.fire('window', 'load');
    assert.equal(h.appended[3].style.top, '1999px');
});

test('bfcacheTimeIsNotCounted', async () => {
    const h = makeEnv();
    const core = createCore(h.env, h.config);
    core.start();
    h.clock.now = 3000;
    h.fire('window', 'pagehide'); // entering bfcache while still "visible"
    h.clock.now = 60000;
    h.fire('window', 'pageshow');
    h.clock.now = 61000;
    h.fire('window', 'pagehide');
    assert.equal((await h.body(0)).t, 2000);
    assert.equal((await h.body(1)).t, 3000);
});

test('onStopCalledOnRevocation', () => {
    const h = makeEnv();
    h.config.manual = true;
    const core = createCore(h.env, h.config);
    core.start();
    let stopped = 0;
    core.push(['use', (c) => {
        c.onStop(() => { throw new Error('x'); });
        c.onStop(() => { stopped++; });
    }]);
    core.push(['consent', true]);
    core.push(['consent', false]);
    assert.equal(stopped, 1);
});

test('eventsOnlyConfigSendsNoTimeOrScrollEvenAfterHideShow', async () => {
    const h = makeEnv();
    h.config.modules = ['events'];
    h.document.documentElement.scrollHeight = 800; // would report s=100 if scroll were measured
    const core = createCore(h.env, h.config);
    core.start();
    h.clock.now = 3000;
    h.document.visibilityState = 'hidden';
    h.fire('document', 'visibilitychange');
    h.clock.now = 5000;
    h.document.visibilityState = 'visible';
    h.fire('document', 'visibilitychange');
    h.fire('window', 'pageshow');
    h.clock.now = 9000;
    core.push(['track', 'cta', 'click']);
    h.fire('window', 'pagehide');
    assert.equal(h.beacons.length, 2);
    for (let i = 0; i < h.beacons.length; i++) {
        const body = await h.body(i);
        assert.equal('t' in body, false, 'beacon ' + i + ' must not contain t');
        assert.equal('s' in body, false, 'beacon ' + i + ' must not contain s');
        assert.equal(body.p, 12);
        assert.ok(body.d > 0);
    }
    assert.deepEqual((await h.body(1)).e, [['cta', 'click']]);
});

test('eventsOnlyConfigSendsOneBeaconWithoutEventsThenOnlyWithEvents', async () => {
    const h = makeEnv();
    h.config.modules = ['events'];
    createCore(h.env, h.config).start();
    h.fire('window', 'pagehide');
    h.fire('window', 'pageshow');
    h.fire('window', 'pagehide');
    assert.equal(h.beacons.length, 1, 'the first beacon marks the view as measured, repeats without events are skipped');
});

test('engagementOffDropsTimeAndScrollContributedByModules', async () => {
    const h = makeEnv();
    h.config.modules = ['events'];
    const core = createCore(h.env, h.config);
    core.start();
    core.push(['use', (c) => c.onFlush(() => ({ t: 99, s: 99, x: 1 }))]);
    h.fire('window', 'pagehide');
    const body = await h.body();
    assert.equal('t' in body, false);
    assert.equal('s' in body, false);
    assert.equal(body.x, 1);
});
