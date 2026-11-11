import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { test } from 'node:test';

function environment() {
    const source = readFileSync(new URL('../../assets/controllers/delivery_list_controller.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export default class', 'globalThis.Delivery = class');
    const context = vm.createContext({ Controller: class {}, URL, window: {location: {origin: 'https://symboost.test'}} });
    vm.runInContext(source, context);
    const controller = new context.Delivery();
    const inputs = [12, 27].map(value => ({value: String(value), checked: false, closest: () => ({classList: {toggle() {}}})}));
    const all = {}, selection = {hidden: true}, count = {}, link = {};
    const fields = {'[data-delivery-select-all]': all, '[data-delivery-selection]': selection,
        '[data-delivery-selection-count]': count, '[data-delivery-selection-link]': link};
    const group = {dataset: {scanUrl: '/management/list/commande/C12345679'}, querySelectorAll: () => inputs, querySelector: key => fields[key]};
    inputs.forEach(input => { input.closest = selector => selector === '.sb-delivery-group' ? group : {classList: {toggle() {}}}; });
    return {controller, group, inputs, all, selection, count, link};
}

test('a partial selection produces a scan URL containing only the checked orders', () => {
    const env = environment();
    env.inputs[1].checked = true;
    env.controller.select({target: env.inputs[1]});
    assert.equal(env.all.indeterminate, true);
    assert.equal(env.selection.hidden, false);
    assert.equal(env.count.textContent, '1 commande sélectionnée');
    assert.deepEqual(new URL(env.link.href).searchParams.getAll('orders[]'), ['27']);
});

test('select all includes only the current client group and clearing hides the action', () => {
    const env = environment();
    const target = {checked: true, closest: () => env.group};
    env.controller.selectAll({target});
    assert.deepEqual(new URL(env.link.href).searchParams.getAll('orders[]'), ['12', '27']);
    assert.equal(env.all.checked, true);
    assert.equal(env.all.indeterminate, false);
    target.checked = false;
    env.controller.selectAll({target});
    assert.equal(env.selection.hidden, true);
    assert.deepEqual(new URL(env.link.href).searchParams.getAll('orders[]'), []);
});
