CREATE TABLE students (student_id INTEGER PRIMARY KEY, user_id INTEGER UNIQUE NOT NULL,
        first_name TEXT NOT NULL, last_name TEXT NOT NULL, preferred_name TEXT NULL);
    CREATE TABLE student_interests (interest_id INTEGER PRIMARY KEY, student_id INTEGER NOT NULL,
        interest_name TEXT NOT NULL, FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE);
    CREATE TABLE interest_groups (
        visibility TEXT NOT NULL DEFAULT 'Public' CHECK (visibility IN ('Public','Private')),
        group_id INTEGER PRIMARY KEY AUTOINCREMENT, version INTEGER NOT NULL DEFAULT 1,
        group_name TEXT NOT NULL, interest_name TEXT NOT NULL,
        created_by_student_id INTEGER NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        normalized_group_name TEXT GENERATED ALWAYS AS (lower(trim(group_name))) STORED COLLATE NOCASE,
        normalized_interest_name TEXT GENERATED ALWAYS AS (lower(trim(interest_name))) STORED COLLATE NOCASE,
        UNIQUE (normalized_interest_name, normalized_group_name),
        FOREIGN KEY (created_by_student_id) REFERENCES students(student_id) ON DELETE SET NULL);
    CREATE TABLE interest_group_memberships (
        group_id INTEGER NOT NULL, student_id INTEGER NOT NULL,
        role TEXT NOT NULL DEFAULT "member" CHECK (role IN ("member", "admin")),
        joined_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (group_id, student_id),
        FOREIGN KEY (group_id) REFERENCES interest_groups(group_id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE CASCADE);
    CREATE TABLE interest_group_posts (
        post_id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL,
        author_student_id INTEGER NULL, body TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (group_id) REFERENCES interest_groups(group_id) ON DELETE CASCADE,
        FOREIGN KEY (author_student_id) REFERENCES students(student_id) ON DELETE SET NULL);
    CREATE INDEX idx_interest_group_posts_group_created
        ON interest_group_posts (group_id, created_at, post_id);
    INSERT INTO students (student_id, user_id, first_name, last_name, preferred_name) VALUES
        (101, 1, "Alice", "Doe", "Ali"), (102, 2, "Bob", "Smith", NULL),
        (103, 3, "Casey", "Jones", NULL);
    INSERT INTO student_interests (student_id, interest_name) VALUES
        (101, "  DATA Science  "), (101, "data science"), (102, "Robotics");

CREATE TABLE interest_group_membership_requests (
 group_id INTEGER NOT NULL REFERENCES interest_groups(group_id) ON DELETE CASCADE,
 student_id INTEGER NOT NULL REFERENCES students(student_id) ON DELETE CASCADE,
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(group_id,student_id));
