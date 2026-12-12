import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import {test} from 'node:test';

function theme() {
    const context = vm.createContext({Intl, Date, window: {matchMedia: () => ({matches: true})}, document: {documentElement: {}},
        getComputedStyle: () => ({getPropertyValue: name => ({'--app-primary': '#123456', '--app-font-family': 'system-ui'}[name] || '')}),
    });
    vm.runInContext(readFileSync(new URL('../../assets/lib/chart_theme.js', import.meta.url), 'utf8').replace(/^export /gm, ''), context);
    return context;
}
test('empty and very large chart data always produce a finite nonzero scale', () => {
    const env = theme();
    for (const data of [[], [0,0], [1,3], [1000000,2]]) {
        const scale = env.chartScale(data);
        assert.ok(Number.isFinite(scale.maximum) && scale.maximum > 0);
        assert.ok(scale.maximum >= Math.max(0, ...data));
        assert.ok(scale.step >= 1);
    }
});
test('Stripe appearance inherits the actual theme and keeps card inputs at 16px', () => {
    const env = theme();
    assert.equal(env.paymentAppearance().variables.colorPrimary, '#123456');
    assert.equal(env.paymentAppearance().variables.fontSizeBase, '16px');
    assert.equal(env.chartTheme().reducedMotion, true);
});
