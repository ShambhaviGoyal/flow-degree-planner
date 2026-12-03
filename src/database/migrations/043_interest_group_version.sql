-- Apply once after migration 012, before deploying versioned group management.
-- ALTER supplies version 1 for existing populated groups as well as new groups.
ALTER TABLE interest_groups ADD COLUMN version INT NOT NULL DEFAULT 1;
