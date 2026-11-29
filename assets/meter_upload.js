(function () {
    'use strict';
    var form = document.getElementById('meter-upload-form');
    if (!form) { return; }
    var site = document.getElementById('meter-upload-site');
    var file = document.getElementById('meter-upload-file');
    var preview = document.getElementById('meter-upload-preview');
    var save = document.getElementById('meter-upload-import');
    var view = document.getElementById('meter-upload-view');
    var message = document.getElementById('meter-upload-message');
    var results = document.getElementById('meter-upload-results');
    var summary = document.getElementById('meter-upload-summary');
    var rows = document.getElementById('meter-upload-rows');
    // Meter page only: shown when the preview finds serials that already exist.
    var overwriteBox = document.getElementById('meter-upload-overwrite-box');
    var overwrite = document.getElementById('meter-upload-overwrite');
    var overwriteText = document.getElementById('meter-upload-overwrite-text');
    var FIELDS = ['physical_location', 'meter_name', 'customer_name', 'meter_config_file', 'modbus_address'];
    var LABELS = {
        physical_location: 'Meter Location', meter_name: 'Meter Serial No',
        customer_name: 'Meter Designation/Tenant', meter_config_file: 'Config File',
        modbus_address: 'Modbus Address'
    };
    var STATUS = {
        ready: 'New (not saved yet)', inserted: 'Added', exists: 'Already exists',
        updated: 'Overwritten', skipped: 'Skipped', invalid: 'Invalid'
    };
    var validated = null;
    var busy = false;
    var hasSites = site.options.length > 1;
    var gatewayMode = form.getAttribute('data-entity') === 'gateway';
    var noun = gatewayMode ? 'gateway' : 'meter';
    var plural = noun + 's';

    function notify(text, kind) {
        message.hidden = false;
        message.className = 'alert alert-' + kind;
        message.textContent = text;
    }

    function controls() {
        site.disabled = busy || !hasSites;
        file.disabled = busy || !hasSites;
        preview.disabled = busy || !hasSites;
        // Existing meters alone are importable only once the user chooses to overwrite them.
        save.disabled = busy || !validated || (validated.count === 0 && !overwriteChosen());
        if (overwrite) { overwrite.disabled = busy; }
        form.setAttribute('aria-busy', busy ? 'true' : 'false');
    }

    function overwriteChosen() {
        return !gatewayMode && !!overwrite && overwrite.checked === true;
    }

    function hideOverwrite() {
        if (overwriteBox) { overwriteBox.hidden = true; }
        if (overwrite) { overwrite.checked = false; }
    }

    function reset() {
        validated = null;
        results.hidden = true;
        view.hidden = true;
        rows.textContent = '';
        message.textContent = '';
        message.hidden = true;
        hideOverwrite();
        controls();
    }

    function cell(row, value, className) {
        var td = document.createElement('td');
        td.textContent = value === null || value === undefined ? '' : String(value);
        if (className) { td.className = className; }
        row.appendChild(td);
        return td;
    }

    function meterRows(fragment, item) {
        var differences = Array.isArray(item.differences) ? item.differences : [];
        var notes = item.errors.concat(item.warnings);
        if (item.existing) {
            notes.push(differences.length
                ? 'Differs from saved: ' + differences.map(function (key) { return LABELS[key]; }).join(', ') + '.'
                : 'Same as the saved values.');
        }
        var row = document.createElement('tr');
        row.className = item.errors.length ? 'danger' : item.existing ? 'info'
            : item.warnings.length ? 'warning' : '';
        cell(row, item.sheet + ' / ' + item.row);
        FIELDS.forEach(function (key) {
            cell(row, item[key], differences.indexOf(key) >= 0 ? 'danger' : '');
        });
        cell(row, STATUS[item.status] || item.status);
        cell(row, notes.join(' '));
        fragment.appendChild(row);
        if (!item.existing) { return; }
        // Saved values directly underneath, so each difference can be judged at a glance.
        var saved = document.createElement('tr');
        saved.className = 'active';
        cell(saved, '↳ Currently saved');
        FIELDS.forEach(function (key) {
            cell(saved, item.existing[key], differences.indexOf(key) >= 0 ? 'danger' : '');
        });
        cell(saved, '');
        cell(saved, '');
        fragment.appendChild(saved);
    }

    function render(report) {
        results.hidden = false;
        rows.textContent = '';
        summary.textContent = (report.dry_run ? 'Preview' : 'Import') +
            ' — Total: ' + report.total + ' | ' + (gatewayMode ? 'Eligible: ' : 'New: ') + report.would_insert +
            (gatewayMode ? '' : ' | Already exist: ' + (report.existing || 0)) +
            ' | Inserted: ' + report.inserted +
            (gatewayMode ? '' : ' | Overwritten: ' + (report.updated || 0)) +
            ' | Skipped: ' + report.skipped +
            ' | Invalid: ' + report.invalid +
            (gatewayMode ? '' : ' | Unmatched gateways: ' + report.unmatched_gateways);
        var fragment = document.createDocumentFragment();
        report.rows.forEach(function (item) {
            if (!gatewayMode) {
                meterRows(fragment, item);
                return;
            }
            var row = document.createElement('tr');
            row.className = item.errors.length ? 'danger' : item.warnings.length ? 'warning' : '';
            cell(row, item.sheet + ' / ' + item.row);
            cell(row, item.rtu_sn_number);
            cell(row, item.mac_addr);
            cell(row, item.rtu_physical_location);
            cell(row, item.phone_no_or_ip_address);
            cell(row, [item.idf_number, item.switch_name, item.idf_port].join(' / '));
            cell(row, item.status === 'ready' ? 'Eligible (not saved)' : item.status);
            cell(row, item.errors.concat(item.warnings).join(' '));
            fragment.appendChild(row);
        });
        rows.appendChild(fragment);
    }

    async function request(url, options) {
        var response = await fetch(url, Object.assign({
            credentials: 'same-origin', cache: 'no-store', redirect: 'error'
        }, options || {}));
        var body;
        try { body = await response.json(); }
        catch (error) { throw new Error('The server did not return an import response. Check your login and try again.'); }
        if (!body || typeof body !== 'object') {
            throw new Error('Unexpected server response. Reload the page and try again.');
        }
        if (!response.ok && !(response.status === 422 && Array.isArray(body.rows))) {
            throw new Error(body.error || 'Request failed. Check your login and try again.');
        }
        return body;
    }

    async function upload(dryRun) {
        if (busy) { return; }
        var selectedFile = file.files[0];
        var selectedSite = site.value;
        if (!selectedSite || !selectedFile) {
            notify('Select a destination site and an Excel workbook.', 'warning');
            return;
        }
        if (!/\.xlsx$/i.test(selectedFile.name) || selectedFile.size > 5242880) {
            reset();
            notify('Choose an .xlsx workbook no larger than 5 MiB.', 'warning');
            return;
        }
        if (!dryRun) {
            if (!validated || validated.file !== selectedFile || validated.site !== selectedSite) {
                reset();
                return;
            }
            var label = site.options[site.selectedIndex].text;
            var replace = overwriteChosen() && validated.existing > 0;
            var question;
            if (replace) {
                question = 'Import ' + validated.count + ' new meter(s) and OVERWRITE ' + validated.existing +
                    ' existing meter(s) in ' + label + ' with the workbook values?' +
                    ' The currently saved Meter Location, Tenant, Config File, Modbus Address, type,' +
                    ' multiplier and gateway link will be replaced. This cannot be undone from this page.';
            } else if (!gatewayMode && validated.existing > 0) {
                question = 'Import ' + validated.count + ' new meter(s) into ' + label + '? ' +
                    validated.existing + ' existing meter(s) will be kept unchanged (not overwritten).';
            } else {
                question = 'Import ' + validated.count + ' new ' + noun + '(s) into ' + label +
                    '? Review all warnings first. Existing ' + plural + ' will not be overwritten.';
            }
            if (!window.confirm(question)) {
                return;
            }
        }
        var sendOverwrite = !dryRun && overwriteChosen();
        validated = null;
        hideOverwrite();
        view.hidden = true;
        busy = true;
        controls();
        notify(dryRun ? 'Validating workbook. No ' + plural + ' are being saved…'
            : 'Importing ' + plural + '. Please wait…', 'info');
        try {
            var token = await request(form.getAttribute('data-token-url'));
            if (typeof token.csrf_token !== 'string' || !token.csrf_token) {
                throw new Error('Unable to obtain an upload token. Log in again and retry.');
            }
            var data = new FormData();
            data.append('site_id', selectedSite);
            data.append('file', selectedFile);
            data.append('dry_run', dryRun ? '1' : '0');
            if (!gatewayMode) { data.append('overwrite', sendOverwrite ? '1' : '0'); }
            var report = await request(form.getAttribute('data-import-url'), {
                method: 'POST', headers: { 'X-CSRF-Token': token.csrf_token }, body: data
            });
            if (!Array.isArray(report.rows)) { throw new Error('Unexpected import results. Please validate again.'); }
            render(report);
            if (report.invalid) {
                notify('Validation failed. No ' + plural + ' were saved. Correct the listed errors and preview again.', 'danger');
            } else if (dryRun && !gatewayMode && report.existing > 0) {
                validated = { file: selectedFile, site: selectedSite, count: report.would_insert,
                    existing: report.existing };
                overwriteText.textContent = report.existing + ' meter serial(s) in this workbook already exist in ' +
                    site.options[site.selectedIndex].text + '. Compare each workbook row with the "Currently saved"' +
                    ' row below it (differences are highlighted). Tick the box to replace the saved values;' +
                    ' otherwise existing meters are kept unchanged.';
                overwriteBox.hidden = false;
                notify('Preview complete. No meters were saved. ' + report.would_insert + ' new, ' +
                    report.existing + ' already exist. Decide whether to overwrite the existing meters, then click Import Meters.',
                    'warning');
            } else if (dryRun && report.would_insert > 0) {
                validated = { file: selectedFile, site: selectedSite, count: report.would_insert, existing: 0 };
                notify('Preview complete. No ' + plural + ' were saved. Review warnings, then click Import ' +
                    (gatewayMode ? 'Gateways.' : 'Meters.'), 'warning');
            } else if (dryRun) {
                notify('Preview complete. No new ' + plural + ' to import; existing ' + plural + ' were skipped.', 'info');
            } else if (!gatewayMode) {
                notify('Import complete. ' + report.inserted + ' meter(s) inserted; ' + (report.updated || 0) +
                    ' overwritten; ' + ((report.existing || 0) - (report.updated || 0)) + ' existing kept; ' +
                    report.skipped + ' skipped.', 'success');
                view.href = form.getAttribute('data-meter-url') + '/' + encodeURIComponent(selectedSite) + '/0';
                view.hidden = false;
            } else {
                notify('Import complete. ' + report.inserted + ' ' + noun + '(s) inserted; ' + report.skipped + ' skipped.', 'success');
                view.href = form.getAttribute('data-meter-url') + '/' + encodeURIComponent(selectedSite) + (gatewayMode ? '' : '/0');
                view.hidden = false;
            }
        } catch (error) {
            results.hidden = true;
            notify((error.message || 'Request failed.') + (dryRun
                ? ' No ' + plural + ' were saved by this preview.'
                : ' If the connection failed, the import may have completed. Preview again before retrying; existing ' + plural + ' will be skipped.'), 'danger');
        } finally {
            busy = false;
            controls();
        }
    }

    form.addEventListener('submit', function (event) { event.preventDefault(); upload(true); });
    save.addEventListener('click', function () { upload(false); });
    site.addEventListener('change', reset);
    file.addEventListener('change', reset);
    if (overwrite) { overwrite.addEventListener('change', controls); }
    if (!window.fetch || !window.FormData) {
        notify('Use a current browser with file-upload support to import meters.', 'warning');
        return;
    }
    controls();
}());
