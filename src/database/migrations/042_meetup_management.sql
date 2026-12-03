-- Apply once after migration 019. Retain slots and their availability relationships.
ALTER TABLE interest_group_meetup_slots
    ADD COLUMN publication_state ENUM('proposed','consumed') NOT NULL DEFAULT 'proposed';
ALTER TABLE interest_group_meetups
    ADD COLUMN version INT NOT NULL DEFAULT 1;
UPDATE interest_group_meetup_slots AS slot
SET publication_state = 'consumed'
WHERE EXISTS (SELECT 1 FROM interest_group_meetups AS meetup
    WHERE meetup.selected_slot_id = slot.slot_id AND meetup.group_id = slot.group_id);
-- Previously deleted meetups leave no evidence in this schema: those former
-- publications cannot be reconstructed automatically. Review external audit records.
