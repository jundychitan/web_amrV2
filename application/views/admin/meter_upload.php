<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<div class="container">
    <div class="panel panel-default">
        <div class="panel-heading"><h1 class="panel-title">Meter Upload</h1></div>
        <div class="panel-body">
            <?php if (!$sites): ?>
            <div class="alert alert-warning">No sites are available.</div>
            <?php endif; ?>
            <noscript><div class="alert alert-warning">JavaScript is required.</div></noscript>
            <form id="meter-upload-form" enctype="multipart/form-data"
                data-import-url="<?php echo htmlspecialchars(site_url('api/meters/import'), ENT_QUOTES, 'UTF-8'); ?>"
                data-token-url="<?php echo htmlspecialchars(site_url('api/meters/import/token'), ENT_QUOTES, 'UTF-8'); ?>"
                data-meter-url="<?php echo htmlspecialchars(site_url('admin/meter_management'), ENT_QUOTES, 'UTF-8'); ?>">
                <div class="form-group">
                    <label for="meter-upload-site">Destination site</label>
                    <select id="meter-upload-site" name="site_id" class="form-control" required>
                        <option value="">Select a site</option>
                        <?php foreach ($sites as $site): ?>
                        <option value="<?php echo (int) $site['id']; ?>"><?php
                            echo htmlspecialchars($site['site_name'].' ('.$site['site_code'].')', ENT_QUOTES, 'UTF-8');
                        ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="meter-upload-file">Excel workbook (.xlsx)</label>
                    <input id="meter-upload-file" name="file" type="file" class="form-control"
                        accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                </div>
                <div id="meter-upload-overwrite-box" class="alert alert-warning" hidden>
                    <p id="meter-upload-overwrite-text"></p>
                    <div class="checkbox">
                        <label><input id="meter-upload-overwrite" type="checkbox">
                            Overwrite the existing meters with the workbook values</label>
                    </div>
                </div>
                <button id="meter-upload-preview" type="submit" class="btn btn-primary" disabled>Validate / Preview</button>
                <button id="meter-upload-import" type="button" class="btn btn-success" disabled>Import Meters</button>
                <a id="meter-upload-view" class="btn btn-default" hidden>View Site Meters</a>
            </form>
            <hr>
            <div id="meter-upload-message" class="alert alert-info" role="status" aria-live="polite" hidden></div>
            <section id="meter-upload-results" hidden aria-labelledby="meter-upload-results-title">
                <h2 id="meter-upload-results-title" class="h4">Results</h2>
                <p id="meter-upload-summary"></p>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped">
                        <thead>
                            <tr><th scope="col">Sheet / Row</th><th scope="col">Meter Location</th>
                                <th scope="col">Meter Serial No</th><th scope="col">Meter Designation/Tenant</th>
                                <th scope="col">Config File</th><th scope="col">Modbus Address</th>
                                <th scope="col">Status</th><th scope="col">Warnings / Errors</th></tr>
                        </thead>
                        <tbody id="meter-upload-rows"></tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
</div>
<?php
// Version the script by its content so browsers fetch the new copy after every deploy.
$upload_script = (defined('FCPATH') ? FCPATH : dirname(APPPATH).'/').'assets/meter_upload.js';
$upload_version = is_file($upload_script) ? substr(sha1_file($upload_script), 0, 12) : '0';
?>
<script src="<?php echo htmlspecialchars(base_url('assets/meter_upload.js').'?v='.$upload_version, ENT_QUOTES, 'UTF-8'); ?>"></script>
