-- Dedicated messaging test accounts. Run once in the team database after checking
-- that the flow284.* emails do not already exist. Existing accounts are not changed.
-- Passwords for these synthetic test accounts are documented in the manual tests.
USE cse442_2026_fall_team_d_db;
START TRANSACTION;
INSERT INTO users (email,password_hash,role) VALUES
('flow284.student.a@buffalo.edu','$2y$12$Lq78Ft3CMDedY8xr0kQANu4wIPUPk/i/RvZkJOh5i.N9UfvFsP57C','student'),
('flow284.student.b@buffalo.edu','$2y$12$Lq78Ft3CMDedY8xr0kQANu4wIPUPk/i/RvZkJOh5i.N9UfvFsP57C','student'),
('flow284.student.c@buffalo.edu','$2y$12$Lq78Ft3CMDedY8xr0kQANu4wIPUPk/i/RvZkJOh5i.N9UfvFsP57C','student'),
('flow284.advisor.a@buffalo.edu','$2y$12$Lq78Ft3CMDedY8xr0kQANu4wIPUPk/i/RvZkJOh5i.N9UfvFsP57C','advisor'),
('flow284.advisor.b@buffalo.edu','$2y$12$Lq78Ft3CMDedY8xr0kQANu4wIPUPk/i/RvZkJOh5i.N9UfvFsP57C','advisor');
INSERT INTO students (user_id,first_name,last_name,email,password_hash,class_year,profile_summary)
SELECT id,'Student',CASE email WHEN 'flow284.student.a@buffalo.edu' THEN 'A' WHEN 'flow284.student.b@buffalo.edu' THEN 'B' ELSE 'C' END,email,password_hash,'Sophomore','Dedicated messaging test account.'
FROM users WHERE email IN ('flow284.student.a@buffalo.edu','flow284.student.b@buffalo.edu','flow284.student.c@buffalo.edu');
INSERT INTO approved_advisors (first_name,last_name,email,department,active,registered) VALUES
('Advisor','A','flow284.advisor.a@buffalo.edu','Messaging Tests',1,1),
('Advisor','B','flow284.advisor.b@buffalo.edu','Messaging Tests',1,1);
INSERT INTO advisor_profiles (user_id,first_name,last_name,department)
SELECT id,'Advisor',CASE email WHEN 'flow284.advisor.a@buffalo.edu' THEN 'A' ELSE 'B' END,'Messaging Tests'
FROM users WHERE email IN ('flow284.advisor.a@buffalo.edu','flow284.advisor.b@buffalo.edu');
INSERT INTO student_advisor_requests (student_id,advisor_user_id,status,decided_at)
SELECT s.student_id,u.id,'Accepted',CURRENT_TIMESTAMP FROM students s CROSS JOIN users u
WHERE s.email IN ('flow284.student.a@buffalo.edu','flow284.student.b@buffalo.edu') AND u.email='flow284.advisor.a@buffalo.edu';
INSERT INTO student_advisor_relationships (student_id,advisor_user_id)
SELECT s.student_id,u.id FROM students s CROSS JOIN users u
WHERE s.email IN ('flow284.student.a@buffalo.edu','flow284.student.b@buffalo.edu') AND u.email='flow284.advisor.a@buffalo.edu';
COMMIT;
SELECT u.email,u.role,COALESCE(CONCAT(s.first_name,' ',s.last_name),CONCAT(p.first_name,' ',p.last_name)) AS display_name,COALESCE(a.email,'Unassigned') AS assigned_advisor
FROM users u LEFT JOIN students s ON s.user_id=u.id LEFT JOIN advisor_profiles p ON p.user_id=u.id
LEFT JOIN student_advisor_relationships r ON r.student_id=s.student_id LEFT JOIN users a ON a.id=r.advisor_user_id
WHERE u.email LIKE 'flow284.%@buffalo.edu' ORDER BY u.role,u.email;
