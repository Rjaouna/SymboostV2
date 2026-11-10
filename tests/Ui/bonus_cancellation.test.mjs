import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import {test} from 'node:test';

for (const refreshOnly of [true, false]) test(refreshOnly ? 'cancelling a bonus refreshes its history without deleting its row' : 'ordinary deletions still remove their row', async () => {
    const events = [], mutations = [];
    const button = {setAttribute() {}, removeAttribute() {}};
    const context = vm.createContext({Controller: class {}, FormData: class {},
        window: {__symBoostAsyncWorkspace: {refresh: async () => events.push('refresh')}},
        fetch: async () => ({ok: true}), parseJson: async () => ({success: true, message: 'Bonus annulé.'}),
        mutation: detail => mutations.push(detail), confirmAction: async () => true,
    });
    vm.runInContext(readFileSync(new URL('../../assets/controllers/ajax_action_controller.js', import.meta.url), 'utf8')
        .replace(/^import .*;\r?\n/gm, '').replace('export default class', 'globalThis.Action = class'), context);
    const controller = new context.Action();
    controller.refreshOnlyValue = refreshOnly;
    controller.element = {action: '/management/bonus/1', method: 'post', setAttribute() {}, removeAttribute() {}, closest: () => ({})};
    controller.removeAffectedRow = () => events.push('remove');
    controller.announce = () => {};
    await controller.submit({preventDefault() {}, submitter: button});
    assert.deepEqual(events, refreshOnly ? ['refresh'] : ['remove', 'refresh']);
    assert.equal(mutations[0].deleted, !refreshOnly);
    assert.equal(mutations[0].updated, refreshOnly);
});
