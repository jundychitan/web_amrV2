-- Make the meter serial number (meter_id) unique in live_meter_data.
-- Required by http_post_server.php, which now upserts with ON DUPLICATE KEY UPDATE.
-- Run once on EVERY database the script writes to (connection.php AND connection_robinsons.php).
-- Back up live_meter_data first.

-- 1) Remove duplicate rows, keeping the newest reading per meter_id
--    (latest datetime; highest id breaks ties).
DELETE older
  FROM live_meter_data AS older
  JOIN live_meter_data AS newer
    ON newer.meter_id = older.meter_id
   AND (newer.`datetime` > older.`datetime`
        OR (newer.`datetime` = older.`datetime` AND newer.id > older.id));

-- 2) Enforce one row per serial number.
ALTER TABLE live_meter_data
  ADD UNIQUE KEY uq_live_meter_data_meter_id (meter_id);
