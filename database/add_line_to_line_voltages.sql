-- Line-to-line voltages (Vab, Vbc, Vca) sent by the gateways.
-- Run BEFORE deploying the matching application code, on every database that
-- receives readings. Safe to run again. Existing readings show 0.
ALTER TABLE meter_data
  ADD COLUMN IF NOT EXISTS vab double NOT NULL DEFAULT 0 AFTER vrms_c,
  ADD COLUMN IF NOT EXISTS vbc double NOT NULL DEFAULT 0 AFTER vab,
  ADD COLUMN IF NOT EXISTS vca double NOT NULL DEFAULT 0 AFTER vbc,
  ALGORITHM=INSTANT;

ALTER TABLE live_meter_data
  ADD COLUMN IF NOT EXISTS vab double NOT NULL DEFAULT 0 AFTER vrms_c,
  ADD COLUMN IF NOT EXISTS vbc double NOT NULL DEFAULT 0 AFTER vab,
  ADD COLUMN IF NOT EXISTS vca double NOT NULL DEFAULT 0 AFTER vbc,
  ALGORITHM=INSTANT;
