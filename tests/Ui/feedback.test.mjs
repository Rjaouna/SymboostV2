import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { test } from 'node:test';

function environment() {
    let time = 0, nextTimer = 1;
    const timers = new Map(), handlers = new Map();
    const descendants = (node) => [node, ...node.children.flatMap(descendants)];
    const matches = (node, selector) => {
        if (selector === 'dialog[open]') return node.tagName === 'dialog' && node.open;
        if (selector === '.modal.show') return node.classList.contains('modal') && node.classList.contains('show');
        if (selector === '.sb-flash-stack:empty') return node.classList.contains('sb-flash-stack') && !node.children.length;
        const attribute = selector.match(/^\[data-([\w-]+)\]$/)?.[1];
        return attribute ? Object.hasOwn(node.dataset, attribute.replace(/-([a-z])/g, (_, letter) => letter.toUpperCase())) : false;
    };
    function element(tagName) {
        const node = { tagName, children: [], dataset: {}, attributes: {}, listeners: new Map(), className: '', textContent: '',
            setAttribute(name, value) { this.attributes[name] = value; },
            append(...children) { children.forEach((child) => { child.remove(); child.parentElement = this; this.children.push(child); }); },
            prepend(child) { child.remove(); child.parentElement = this; this.children.unshift(child); },
            remove() { if (this.parentElement) this.parentElement.children = this.parentElement.children.filter((child) => child !== this); this.parentElement = null; },
            contains(other) { return descendants(this).includes(other); },
            querySelectorAll(selector) { return descendants(this).slice(1).filter((child) => matches(child, selector)); },
            querySelector(selector) { return this.querySelectorAll(selector)[0] || null; },
            addEventListener(name, callback) { this.listeners.set(name, callback); },
            emit(name, event = {}) { this.listeners.get(name)?.(event); },
            focus() { document.activeElement = this; },
            get isConnected() { return document.body.contains(this); },
        };
        node.classList = {
            contains: (value) => node.className.split(' ').includes(value),
            toggle: (value, active) => { node.className = node.className.split(' ').filter((name) => name && name !== value).concat(active ? [value] : []).join(' '); },
        };
        return node;
    }
    const document = { hidden: false, createElement: element,
        addEventListener(name, callback) { const list = handlers.get(name) || []; list.push(callback); handlers.set(name, list); },
        emit(name, detail) { (handlers.get(name) || []).forEach((callback) => callback({ detail })); },
        querySelectorAll(selector) { return this.body.querySelectorAll(selector); },
    };
    document.body = element('body');
    document.activeElement = element('button'); document.body.append(document.activeElement);
    const window = {
        setTimeout(callback, delay) { const id = nextTimer++; timers.set(id, { callback, at: time + delay }); return id; },
        clearTimeout(id) { timers.delete(id); },
        addEventListener() {},
    };
    const context = vm.createContext({ document, Date: { now: () => time }, window });
    let errorSource = readFileSync(new URL('../../assets/lib/error_state.js', import.meta.url), 'utf8').replace(/^export /gm, '');
    errorSource += '\nglobalThis.ErrorState = { errorPresentation, userErrorMessage };';
    let source = readFileSync(new URL('../../assets/lib/feedback.js', import.meta.url), 'utf8')
        .replace(/^import \{ errorPresentation, userErrorMessage \} from '\.\/error_state\.js';\s*/m, '')
        .replace(/^export /gm, '');
    source += '\nglobalThis.Center = FeedbackCenter; globalThis.initialize = initializeFeedback;';
    vm.runInContext(`${errorSource}\n${source}`, context);
    const tick = (duration) => {
        const end = time + duration;
        while ([...timers.values()].some((timer) => timer.at <= end)) {
            const [id, timer] = [...timers].sort((a, b) => a[1].at - b[1].at)[0];
            time = timer.at; timers.delete(id); timer.callback();
        }
        time = end;
    };
    return { center: context.initialize(), context, document, element, timers, tick, handlers, descendants };
}

test('all severities have accessible roles and untrusted messages remain literal text', () => {
    const env = environment();
    const card = env.center.notify({ message: '<img src=x onerror=alert(1)>', isError: true });
    assert.equal(card.attributes.role, 'alert');
    assert.equal(card.attributes['aria-live'], 'assertive');
    assert.equal(card.querySelector('[data-feedback-message]').textContent, '<img src=x onerror=alert(1)>');
    assert.equal(env.descendants(card).some((node) => node.tagName === 'img'), false);
    const info = env.center.notify({ message: 'Information utile', level: 'notice' });
    assert.equal(info.dataset.level, 'info');
    assert.equal(info.attributes.role, 'status');
    assert.equal(env.center.notify({ message: '' }), null);
});

test('uncaught JavaScript diagnostics are kept out of user notifications', () => {
    const env = environment();
    const diagnostics = [];
    env.context.console = { error: (...args) => diagnostics.push(args) };
    env.center.reportUnhandled({ name: 'Error', message: 'Script error.' });
    assert.equal(env.center.records.size, 0);
    assert.equal(diagnostics.length, 1);
    assert.match(diagnostics[0][0], /Erreur JavaScript non interceptée/);
});

test('success expires after reading time but warnings and errors remain until closed', () => {
    const env = environment();
    env.center.notify({ message: 'Vente enregistrée.' });
    const warning = env.center.notify({ message: 'Une vérification reste nécessaire.', level: 'warning' });
    const error = env.center.notify({ message: 'Le serveur n’a pas confirmé.', level: 'error' });
    env.tick(7000);
    assert.equal(env.center.records.size, 2);
    env.tick(60000);
    assert.equal(env.center.records.has(error), true);
    warning.querySelector('[data-notification-close]').emit('click', { preventDefault() {}, stopPropagation() {} });
    assert.equal(env.center.records.size, 1);
});

test('hover, keyboard focus and a hidden tab pause the remaining reading time', () => {
    const env = environment();
    const card = env.center.notify({ message: 'Votre commande est enregistrée.' });
    env.tick(2000); card.emit('pointerenter'); env.tick(10000);
    assert.equal(env.center.records.size, 1);
    card.emit('focusin'); card.emit('pointerleave'); env.tick(10000);
    assert.equal(env.center.records.size, 1);
    card.emit('focusout', { relatedTarget: null }); env.tick(1000);
    env.document.hidden = true; env.document.emit('visibilitychange'); env.tick(10000);
    assert.equal(env.center.records.size, 1);
    env.document.hidden = false; env.document.emit('visibilitychange'); env.tick(4000);
    assert.equal(env.center.records.size, 0);
});

test('identical repeated messages merge and renew their duration without hiding other messages', () => {
    const env = environment();
    const first = env.center.notify({ message: 'Enregistré.' }); env.tick(5000);
    assert.equal(env.center.notify({ message: 'Enregistré.' }), first);
    env.center.notify({ message: 'Erreur distincte.', level: 'error' });
    env.tick(2000); assert.equal(env.center.records.size, 2);
    env.tick(5000); assert.equal(env.center.records.size, 1);
});

test('notifications follow the active native dialog and return outside it on close', () => {
    const env = environment();
    env.center.notify({ message: 'Enregistrement en cours.', level: 'info' });
    const dialog = env.element('dialog'); dialog.open = true; env.document.body.append(dialog);
    env.center.notify({ message: 'Enregistrement en cours.', level: 'info' });
    assert.equal(env.center.host.parentElement, dialog);
    dialog.open = false; env.document.emit('close');
    assert.equal(env.center.host.parentElement, env.document.body);
});

test('server flashes are adopted only once and Turbo cache cleanup releases every timer', () => {
    const env = environment();
    const card = env.element('div');
    card.dataset.sbNotification = ''; card.dataset.level = 'danger';
    const message = env.element('div'); message.dataset.feedbackMessage = ''; message.textContent = 'Message serveur';
    card.append(message); env.document.body.append(card);
    env.center.initialize(); env.center.initialize();
    assert.equal(env.center.records.size, 1);
    assert.equal(card.dataset.level, 'error');
    assert.equal(card.attributes.role, 'alert');
    assert.equal(env.context.initialize(), env.center);
    assert.equal(env.handlers.get('sb:ajax-feedback').length, 1);
    env.center.notify({ message: 'Un succès.' });
    env.document.emit('turbo:before-cache');
    card.emit('pointerleave'); card.emit('focusout', { relatedTarget: null });
    assert.equal(env.timers.size, 0);
    assert.equal(env.center.records.size, 0);
    assert.equal(card.isConnected, false);
});
