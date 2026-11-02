import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { test } from 'node:test';

function preview(catalog = false) {
    const revoked = [];
    const context = vm.createContext({Controller: class {}, URL: {createObjectURL: () => 'blob:new-picture', revokeObjectURL: url => revoked.push(url)}});
    const source = readFileSync(new URL('../../assets/controllers/image_preview_controller.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export default class', 'globalThis.ImagePreview = class');
    vm.runInContext(source, context);
    const controller = new context.ImagePreview();
    controller.previewTarget = {getAttribute: () => '/current.png', src: '/current.png', hidden: false};
    controller.inputTarget = {files: [], value: ''};
    controller.hasCurrentValue = catalog;
    controller.currentValue = '/current.png';
    controller.hasFallbackValue = catalog;
    controller.fallbackValue = '/sim-5.svg';
    controller.hasRemoveTarget = catalog;
    controller.removeTarget = {checked: false};
    controller.hasCaptionTarget = catalog;
    controller.captionTarget = {};
    controller.connect();
    return {controller, revoked};
}

test('existing banner and logo previews retain the update action without catalog targets', () => {
    const {controller, revoked} = preview();
    controller.inputTarget.files = [{type: 'image/gif', size: 10}];
    controller.update();
    assert.equal(controller.previewTarget.src, 'blob:new-picture');
    controller.inputTarget.files = [];
    controller.update();
    assert.equal(controller.previewTarget.src, '/current.png');
    assert.deepEqual(revoked, ['blob:new-picture']);
});

test('a SIM image can be replaced and restored to its bundled artwork', () => {
    const {controller, revoked} = preview(true);
    controller.removeTarget.checked = true;
    controller.inputTarget.files = [{type: 'image/png', size: 50}];
    controller.choose();
    assert.equal(controller.removeTarget.checked, false);
    assert.equal(controller.previewTarget.src, 'blob:new-picture');
    controller.removeTarget.checked = true;
    controller.restore();
    assert.equal(controller.previewTarget.src, '/sim-5.svg');
    assert.equal(controller.inputTarget.value, '');
    assert.deepEqual(revoked, ['blob:new-picture']);
});

test('an invalid replacement restores a usable preview instead of a revoked object URL', () => {
    const {controller} = preview(true);
    controller.inputTarget.files = [{type: 'image/png', size: 50}];
    controller.choose();
    controller.inputTarget.files = [{type: 'image/svg+xml', size: 50}];
    controller.choose();
    assert.equal(controller.previewTarget.src, '/current.png');
    assert.match(controller.captionTarget.textContent, /PNG, JPG ou WebP/);
});
