(function (window) {
    'use strict';
    var messages = {
        400: 'Choose valid report filters.',
        401: 'Your session has expired. Please sign in again.',
        403: 'You do not have permission to download this report.',
        404: 'Report unavailable. Generate it again.',
        405: 'This report requires a different request method.',
        422: 'The report is too large. Choose a narrower date, site or building filter.'
    };
    window.ReportDownloads = {
        message: function (status) {
            return messages[status] || 'Unable to generate the report. Please try again later.';
        }
    };
    if (window.jQuery) {
        window.jQuery(document).ajaxError(function (event, response, settings) {
            if (/\/report_action\/(?:meter_logs_post|meter_fifteen_report_post|meter_hourly_demand_report_post|meter_hourly_consumption_report_post|meter_daily_report_post)(?:[?\/]|$)/i.test(settings.url || '')) {
                var result = document.getElementById('report_result');
                if (result) { result.textContent = window.ReportDownloads.message(response.status); }
            }
        });
    }
}(window));
