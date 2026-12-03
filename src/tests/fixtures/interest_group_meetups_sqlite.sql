    CREATE TABLE interest_group_meetup_slots (
        slot_id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL,
        starts_at_utc TEXT NOT NULL, ends_at_utc TEXT NOT NULL, publication_state TEXT NOT NULL DEFAULT "proposed",
        created_by_student_id INTEGER NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE (group_id, starts_at_utc, ends_at_utc), UNIQUE (slot_id, group_id),
        FOREIGN KEY (group_id) REFERENCES interest_groups(group_id) ON DELETE CASCADE,
        FOREIGN KEY (created_by_student_id) REFERENCES students(student_id) ON DELETE SET NULL,
        CHECK (ends_at_utc > starts_at_utc));
    CREATE TABLE interest_group_meetup_availability (
        slot_id INTEGER NOT NULL, group_id INTEGER NOT NULL, student_id INTEGER NOT NULL,
        status TEXT NOT NULL CHECK (status IN ("available", "maybe", "unavailable")),
        updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (slot_id, student_id),
        FOREIGN KEY (slot_id, group_id) REFERENCES interest_group_meetup_slots(slot_id, group_id) ON DELETE CASCADE,
        FOREIGN KEY (group_id, student_id) REFERENCES interest_group_memberships(group_id, student_id) ON DELETE CASCADE);
    CREATE TABLE interest_group_meetups (
        meetup_id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL,
        selected_slot_id INTEGER NOT NULL UNIQUE, title TEXT NOT NULL, location TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 1,
        starts_at_utc TEXT NOT NULL, ends_at_utc TEXT NOT NULL,
        published_by_student_id INTEGER NULL, published_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (group_id) REFERENCES interest_groups(group_id) ON DELETE CASCADE,
        FOREIGN KEY (selected_slot_id, group_id) REFERENCES interest_group_meetup_slots(slot_id, group_id) ON DELETE CASCADE,
        FOREIGN KEY (published_by_student_id) REFERENCES students(student_id) ON DELETE SET NULL,
        CHECK (ends_at_utc > starts_at_utc));

