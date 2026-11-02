import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { test } from 'node:test';

function navigation() {
    const calls = [];
    const mobile = {classList: {contains: () => false}};
    const context = vm.createContext({Controller: class {}, window: {innerHeight: 800, bootstrap: {
        Offcanvas: {getInstance: () => ({hide: () => calls.push('hide-mobile')})},
        Modal: {getOrCreateInstance: () => ({show: () => calls.push('show-confirmation')})},
    }}});
    const source = readFileSync(new URL('../../assets/controllers/admin_navigation_controller.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export default class', 'globalThis.Navigation = class');
    vm.runInContext(source, context);
    const controller = new context.Navigation();
    controller.groupTargets = [];
    controller.panelTargets = [];
    controller.element = {querySelector: selector => selector === '#mobileNavigation' ? mobile : {}};
    return {controller, mobile, calls};
}

test('Escape closes the desktop submenu and restores keyboard focus to its category', () => {
    const {controller, calls} = navigation();
    const group = {open: true, classList: {contains: () => true}, querySelector: () => ({focus: () => calls.push('focus-category')})};
    controller.groupTargets = [group];
    controller.keydown({key: 'Escape', preventDefault: () => calls.push('prevent-default')});
    assert.equal(group.open, false);
    assert.deepEqual(calls, ['prevent-default', 'focus-category']);
});

test('normal navigation closes menus while a modified click preserves the current workspace', () => {
    const {controller, calls} = navigation();
    const group = {open: true};
    controller.groupTargets = [group];
    controller.follow({button: 0, ctrlKey: true});
    assert.equal(group.open, true);
    assert.deepEqual(calls, []);
    controller.follow({button: 0});
    assert.equal(group.open, false);
    assert.deepEqual(calls, ['hide-mobile']);
});

test('the sensitive reset confirmation waits until the mobile drawer has closed', () => {
    const {controller, mobile, calls} = navigation();
    let onHidden;
    mobile.classList.contains = () => true;
    mobile.addEventListener = (name, callback, options) => {
        assert.equal(name, 'hidden.bs.offcanvas');
        assert.equal(options.once, true);
        onHidden = callback;
    };
    controller.confirmReset({preventDefault() {}});
    assert.deepEqual(calls, ['hide-mobile']);
    onHidden();
    assert.deepEqual(calls, ['hide-mobile', 'show-confirmation']);
});

test('a flyout near the bottom stays inside the viewport', () => {
    const {controller} = navigation();
    const group = {open: true, querySelector: () => ({getBoundingClientRect: () => ({top: 740})})};
    const panel = {offsetHeight: 350, style: {}, closest: () => group};
    controller.panelTargets = [panel];
    controller.reposition();
    assert.equal(panel.style.top, '434px');
});
