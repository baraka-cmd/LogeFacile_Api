-- LogeFacile: align the production TiDB banners table with the API schema.
-- Run against the production database only after taking a backup.
--
-- IMPORTANT:
-- 1) Inspect first: SHOW COLUMNS FROM banners;
-- 2) Run the two MODIFY statements.
-- 3) Run each ADD COLUMN only if that column is absent in SHOW COLUMNS.
--    Do not rerun an ADD COLUMN that already exists.
-- 4) Verify again with SHOW COLUMNS FROM banners;

-- The legacy table used ENUM values for target_type and position.
-- LogeFacile now stores internal_route/external_url and the "home" placement.
ALTER TABLE banners
    MODIFY COLUMN target_type VARCHAR(30) NOT NULL DEFAULT 'none';

ALTER TABLE banners
    MODIFY COLUMN position VARCHAR(30) NOT NULL DEFAULT 'home_top';

-- Add these columns only when missing:
ALTER TABLE banners
    ADD COLUMN target_key VARCHAR(100) NULL AFTER target_id;

ALTER TABLE banners
    ADD COLUMN created_by BIGINT UNSIGNED NULL AFTER is_animated;

ALTER TABLE banners
    ADD COLUMN audience VARCHAR(20) NOT NULL DEFAULT 'all' AFTER position;

-- Optional performance index; create only if it does not already exist.
-- CREATE INDEX banners_audience_idx ON banners (audience);

-- Expected final columns used by BannerController:
-- title, subtitle, description, image, image_mobile, thumbnail,
-- target_type, target_id, target_key, external_url, created_by,
-- position, audience, sort_order, start_date, end_date,
-- is_active, is_animated, created_at, updated_at, deleted_at.
