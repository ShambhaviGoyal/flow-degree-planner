-- Student to-do planner. Students add their own tasks; advisors can assign tasks to students they advise
-- (source = 'advisor'). Run ONCE per database.
CREATE TABLE todos (
    todo_id INT NOT NULL AUTO_INCREMENT,
    student_user_id INT NOT NULL,
    source ENUM('self','advisor') NOT NULL DEFAULT 'self',
    assigned_by_user_id INT NULL DEFAULT NULL,
    title VARCHAR(150) NOT NULL,
    notes VARCHAR(1000) NOT NULL DEFAULT '',
    due_date DATE NULL DEFAULT NULL,
    created_at DATETIME NOT NULL,
    completed_at DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (todo_id),
    KEY student_open (student_user_id, completed_at, due_date),
    KEY advisor_assigned (assigned_by_user_id, completed_at),
    CONSTRAINT fk_todos_student FOREIGN KEY (student_user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_todos_advisor FOREIGN KEY (assigned_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
