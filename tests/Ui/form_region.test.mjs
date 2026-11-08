import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import {test} from 'node:test';

function environment(otherFormDirty = false) {
    const calls = {announcements: [], replacements: [], focus: [], scroll: []};
    const attributes = {};
    const feedback = {hidden: false, classList: {remove() {}, add() {}}, setAttribute() {}, focus: options => calls.focus.push(options)};
    const replacement = {querySelector: selector => selector === 'form' ? {setAttribute: (name, value) => {attributes[name] = value;}} : feedback};
    const current = {replaceWith: next => {calls.replacements.push(next); content.scrollTop = 0;}};
    const content = {scrollTop: 870, scrollLeft: 0, querySelector: () => otherFormDirty || attributes['data-sb-dirty'] ? {} : null};
    const document = {getElementById: id => id === 'sb-password-reset' ? current : {querySelector: () => content}};
    const page = {getElementById: () => replacement};
    const source = readFileSync(new URL('../../assets/lib/async_workspace.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export class', 'globalThis.AsyncWorkspace = class').replace('export function', 'function');
    const context = vm.createContext({document, window: {scrollX: 0, scrollY: 920, scrollTo: position => calls.scroll.push(position)},
        disposeUi() {}, initializeContent() {}, announce: (...args) => calls.announcements.push(args)});
    vm.runInContext(source, context);
    const workspace = Object.create(context.AsyncWorkspace.prototype);
    return {workspace, content, page, replacement, feedback, calls, attributes, form: {dataset: {sbUpdateRegion: 'sb-password-reset'}}};
}

test('a successful password-region replacement preserves panel scroll and unsaved changes in the other form', () => {
    const env = environment(true);
    env.workspace.replaceFormRegion(env.form, env.page, true, true);
    assert.deepEqual(env.calls.replacements, [env.replacement]);
    assert.equal(env.content.scrollTop, 870);
    assert.equal(env.workspace.dirty, true);
    assert.equal(env.calls.focus[0].preventScroll, true);
    assert.equal(env.calls.announcements.length, 0);
});

test('a failed validation updates the local fields and feedback without resetting the panel to the top', () => {
    const env = environment();
    env.workspace.replaceFormRegion(env.form, env.page, true, false);
    assert.equal(env.content.scrollTop, 870);
    assert.equal(env.workspace.dirty, true);
    assert.equal(env.attributes['data-sb-dirty'], 'true');
    assert.equal(env.calls.focus[0].preventScroll, true);
});

test('a direct-page submission keeps the window scroll and clears only its successful form dirty state', () => {
    const env = environment();
    env.workspace.replaceFormRegion(env.form, env.page, false, true);
    assert.equal(env.calls.scroll[0].top, 920);
    assert.equal(env.calls.scroll[0].left, 0);
    assert.equal(env.attributes['data-sb-dirty'], undefined);
});

test('an uncertain network result uses the existing local feedback without announcing success or replacing the form', () => {
    const env = environment();
    env.feedback.hidden = true;
    env.form.querySelector = () => env.feedback;
    env.workspace.showFormError(env.form, 'La demande n’a pas pu être confirmée.');
    assert.equal(env.feedback.hidden, false);
    assert.equal(env.feedback.textContent, 'La demande n’a pas pu être confirmée.');
    assert.equal(env.calls.replacements.length, 0);
    assert.equal(env.calls.announcements.length, 0);
    assert.equal(env.calls.focus[0].preventScroll, true);
});
