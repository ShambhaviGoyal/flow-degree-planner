-- Apply once after migration 043, before deploying visibility-aware endpoints.
-- Existing groups remain Public; no membership or content rows are changed.
ALTER TABLE interest_groups ADD COLUMN visibility ENUM('Public','Private') NOT NULL DEFAULT 'Public';
