CREATE TABLE courses (
    course_id INT NOT NULL AUTO_INCREMENT,
    course_code VARCHAR(20) NOT NULL,
    title VARCHAR(150) NOT NULL,
    credits TINYINT UNSIGNED NOT NULL,
    professor VARCHAR(100) NOT NULL,
    meeting_time VARCHAR(50) NOT NULL,
    location VARCHAR(100) NOT NULL,
    created_by INT DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (course_id),
    UNIQUE KEY course_code (course_code),
    KEY created_by (created_by),
    CONSTRAINT fk_courses_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
