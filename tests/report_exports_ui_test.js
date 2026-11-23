'use strict';
const assert = require('assert');
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const root = path.join(__dirname, '..');
const helper = fs.readFileSync(path.join(root, 'assets/report_downloads.js'), 'utf8');
for (const name of ['meter_abp_report.php', 'meter_location_sap_report.php', 'meter_location_sap_list_report.php']) {
    const view = fs.readFileSync(path.join(root, 'application/views/report', name), 'utf8')
        .replace(/<\?php[\s\S]*?\?>/g, '/amr/');
    const script = Array.from(view.matchAll(/<script[^>]*>([\s\S]*?)<\/script>/g))
        .map(match => match[1]).find(text => text.includes('function showResult'));
    const values = {
        '#meter': 'SITE & "quoted"', '#meter_role': 'Client Meter', '#date_start': '2026-11-01',
        '#building_list': 'B&1', '#sap_version': 'meter_location_sap_report_post_new',
        '#list_type': 'meter_location_sap_list_report_post'
    };
    const result = { textContent: '', innerHTML: '' };
    let xhr, onError;
    function Request() {
        xhr = this;
        this.open = (method, url) => { this.url = url; };
        this.send = () => {};
    }
    const sandbox = {
        window: { XMLHttpRequest: Request, jQuery: () => ({ ajaxError: callback => { onError = callback; } }) },
        XMLHttpRequest: Request, document: { getElementById: () => result },
        $: selector => typeof selector === 'function' ? undefined : { val: () => values[selector] }
    };
    vm.createContext(sandbox);
    vm.runInContext(helper, sandbox);
    vm.runInContext(script, sandbox);
    sandbox.showResult({ preventDefault: () => {} });
    const url = new URL(xhr.url, 'http://example.invalid');
    assert.strictEqual(url.searchParams.get(name === 'meter_location_sap_report.php' ? 'meter_name' : 'business_entity'), values['#meter']);
    xhr.readyState = 4; xhr.status = 403; xhr.responseText = '<script>unsafe error</script>';
    xhr.onreadystatechange();
    assert.strictEqual(result.textContent, 'You do not have permission to download this report.');
    assert(!result.innerHTML.includes('unsafe'));
    onError(null, { status: 422 }, { url: '/amr/index.php/Report_action/meter_logs_post' });
    assert(result.textContent.includes('too large'));
}
console.log('PASS: all report-page URL encoding and safe error messages.');
