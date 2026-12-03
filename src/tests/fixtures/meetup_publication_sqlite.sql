CREATE TABLE IF NOT EXISTS interest_group_posts (
 post_id INTEGER PRIMARY KEY AUTOINCREMENT,group_id INTEGER NOT NULL,author_student_id INTEGER,
 body TEXT NOT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(group_id) REFERENCES interest_groups(group_id) ON DELETE CASCADE,
 FOREIGN KEY(author_student_id) REFERENCES students(student_id) ON DELETE SET NULL);
CREATE TABLE IF NOT EXISTS notifications (
 notification_id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL,type TEXT NOT NULL,title TEXT NOT NULL,
 body TEXT NOT NULL DEFAULT '',link TEXT,dedupe_key TEXT,created_at TEXT NOT NULL,read_at TEXT,dismissed_at TEXT,
 UNIQUE(user_id,dedupe_key));
CREATE TABLE interest_group_meetup_announcements (
 source_slot_id INTEGER PRIMARY KEY,group_id INTEGER NOT NULL,meetup_id INTEGER UNIQUE,post_id INTEGER NOT NULL UNIQUE,
 event_title TEXT,event_location TEXT,starts_at_utc TEXT,ends_at_utc TEXT,
 publication_title TEXT NOT NULL,publication_location TEXT NOT NULL,state TEXT NOT NULL DEFAULT 'published' CHECK(state IN ('published','cancelled')),
 FOREIGN KEY(source_slot_id,group_id) REFERENCES interest_group_meetup_slots(slot_id,group_id) ON DELETE CASCADE,
 FOREIGN KEY(group_id) REFERENCES interest_groups(group_id) ON DELETE CASCADE,
 FOREIGN KEY(meetup_id) REFERENCES interest_group_meetups(meetup_id) ON DELETE SET NULL,
 FOREIGN KEY(post_id) REFERENCES interest_group_posts(post_id) ON DELETE CASCADE);

CREATE TABLE interest_group_meetup_rsvps (
 meetup_id INTEGER NOT NULL,group_id INTEGER NOT NULL,student_id INTEGER NOT NULL,created_at TEXT DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(meetup_id,student_id),FOREIGN KEY(meetup_id) REFERENCES interest_group_meetups(meetup_id) ON DELETE CASCADE,
 FOREIGN KEY(group_id,student_id) REFERENCES interest_group_memberships(group_id,student_id) ON DELETE CASCADE);
