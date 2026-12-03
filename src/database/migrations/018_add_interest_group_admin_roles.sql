-- Add group-scoped roles without granting privileges to former creators or other members.
ALTER TABLE interest_group_memberships
    ADD COLUMN `role` ENUM('member','admin') NOT NULL DEFAULT 'member' AFTER student_id,
    ADD KEY idx_interest_group_memberships_group_role (group_id, `role`);

-- Only a creator who still has a membership becomes an admin.
UPDATE interest_group_memberships AS m
SET `role` = 'admin'
WHERE EXISTS (
    SELECT 1 FROM interest_groups AS g
    WHERE g.group_id = m.group_id AND g.created_by_student_id = m.student_id
);

-- Review these groups and assign an admin through an approved recovery process.
-- Do not automatically promote an arbitrary member.
SELECT g.group_id, g.group_name, g.created_by_student_id
FROM interest_groups AS g
WHERE NOT EXISTS (
    SELECT 1 FROM interest_group_memberships AS m
    WHERE m.group_id = g.group_id AND m.`role` = 'admin'
)
ORDER BY g.group_id;
