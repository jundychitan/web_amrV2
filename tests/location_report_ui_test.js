'use strict';
const assert = require('assert');
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const view = fs.readFileSync(path.join(__dirname, '../application/views/report/meter_location_report.php'), 'utf8');
const script = view.match(/<script[^>]*>([\s\S]*?)<\/script>/)[1]
    .replace('<?php echo base_url(); ?>', '/amr/');
const values = {
    '#meter': "SITE & 'quoted'", '#date_log': '2026-11-01 - 2026-11-23',
    '#meter_role': 'Client Meter', '#sap_info': 'No', '#building_list': "B&1'X"
};
const result = { innerHTML: '', textContent: '' };
let xhr;
function Request() {
    xhr = this;
    this.open = (method, url) => { this.method = method; this.url = url; };
    this.send = () => {};
}
const sandbox = {
    window: { XMLHttpRequest: Request }, XMLHttpRequest: Request,
    document: { getElementById: () => result },
    $: selector => typeof selector === 'function' ? undefined : { val: () => values[selector] }
};
vm.createContext(sandbox);
vm.runInContext(script, sandbox);
let prevented = false;
sandbox.showResult({ preventDefault: () => { prevented = true; } });
assert(prevented);
const url = new URL(xhr.url, 'http://example.invalid');
assert.strictEqual(url.searchParams.get('meter_name'), values['#meter']);
assert.strictEqual(url.searchParams.get('building_list'), values['#building_list']);
assert.strictEqual(url.searchParams.get('meter_role'), 'Client Meter');
assert.strictEqual(result.textContent, 'Loading...');
xhr.readyState = 4;
xhr.status = 403;
xhr.responseText = '<script>untrusted error</script>';
xhr.onreadystatechange();
assert.strictEqual(result.textContent, 'You do not have access to reports for this site.');
assert(!result.innerHTML.includes('untrusted'));
xhr.status = 200;
xhr.responseText = '<div>authorized preview</div>';
xhr.onreadystatechange();
assert.strictEqual(result.innerHTML, xhr.responseText);
for (const status of [400, 401, 422, 503]) {
    xhr.status = status;
    xhr.onreadystatechange();
    assert.notStrictEqual(result.textContent, 'Loading...');
    assert(!result.textContent.includes('<script>'));
}
values['#building_list'] = undefined;
sandbox.showResult();
assert.strictEqual(new URL(xhr.url, 'http://example.invalid').searchParams.get('building_list'), 'All');
console.log('PASS: Location preview URL encoding and safe HTTP error states.');
