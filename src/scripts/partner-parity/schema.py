"""Compose an empty school schema from reviewed canonical structure, never UB data."""
from pathlib import Path
import re


def school_schema(source: Path) -> str:
    database = source / 'src/database'
    baseline = (database / 'schema/flow.sql').read_text()
    # Current availability UI supports both schemas. Use the block schema to retain
    # cancellation/rescheduling/notifications, matching the existing live workflow.
    start = baseline.index('CREATE TABLE advisor_availability (')
    end = baseline.index('-- Student interest groups', start)
    block = (database / 'migrations/007_create_advisor_availability.sql').read_text()
    baseline = baseline[:start] + block + '\n' + baseline[end:]
    additions = ['009_create_advisor_registration.sql','010_create_student_course_schedule.sql',
        '011_create_degree_program_course_layout.sql','013_create_meeting_records.sql',
        '015_add_student_degree_plan_grades_comments.sql','015_create_degree_program_builder.sql',
        '016_allow_nullable_course_offerings.sql','017_create_degree_program_requirement_slots.sql',
        '020_create_student_flowsheet_preferences.sql','024_student_flowsheet_v5.sql',
        '025_degree_program_draft_publish.sql','026_student_profile_extensions.sql',
        '027_appointment_cancellation.sql','028_appointment_reschedule.sql','029_notifications.sql',
        '044_relational_student_flowsheet.sql','048_todos.sql',
        '049_create_student_advisor_relationships.sql']
    # Profile task branches can be reviewed independently; include the additive
    # migrations that are actually present in the assembled source.
    additions += [name for name in ['052_student_profile_experience.sql', '053_advisor_profile_extensions.sql']
                  if (database / 'migrations' / name).is_file()]
    # Messaging tables are additive and shared by canonical and school schemas.
    # Avoid appending the migration twice if the baseline already includes it.
    messaging = database / 'migrations/057_advising_messages.sql'
    if messaging.is_file() and not re.search(r'CREATE TABLE(?: IF NOT EXISTS)?\s+`?advising_messages`?\s*\(', baseline, re.I):
        additions.append(messaging.name)
    pieces = [baseline]
    for name in additions:
        sql = (database / 'migrations' / name).read_text()
        if name == '015_add_student_degree_plan_grades_comments.sql':
            # The current canonical plan already includes these optional fields.
            definition = re.search(r'CREATE TABLE\s+`?student_degree_plan`?\s*\((.*?)\)\s*ENGINE', baseline, re.I | re.S)
            if definition and all(re.search(r'\b' + column + r'\s+(?:VARCHAR|TEXT)\b', definition.group(1), re.I) for column in ['grade', 'comments']):
                continue
        if name == '049_create_student_advisor_relationships.sql':
            # New canonical schemas already contain these definitions. Retain
            # their current structure rather than appending the older migration.
            tables = re.findall(r'CREATE TABLE(?: IF NOT EXISTS)?\s+`?(\w+)', sql, re.I)
            existing = set(re.findall(r'CREATE TABLE(?: IF NOT EXISTS)?\s+`?(\w+)', baseline, re.I))
            if tables and all(table in existing for table in tables):
                continue
            if any(table in existing for table in tables):
                raise ValueError('Canonical advisor relationship schema is incomplete')
        if name == '009_create_advisor_registration.sql':
            sql = sql.split('-- Example approved advisors')[0]
        pieces.append('\n-- Canonical structure: ' + name + '\n' + sql)
    # Do not run 021–023: they contain Accounting seeds and an explicit USE of UB.
    pieces.append('''
CREATE TABLE course_requisite_rules (
 course_id INT NOT NULL PRIMARY KEY,
 definition_json JSON NOT NULL,
 FOREIGN KEY (course_id) REFERENCES courses(course_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE school_account_links (
 registration_id CHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 user_id INT NOT NULL UNIQUE,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE school_curriculum_sources (
 program_id INT NOT NULL PRIMARY KEY,
 source_url VARCHAR(1000) NOT NULL,
 source_edition VARCHAR(100) NOT NULL,
 review_status VARCHAR(20) NOT NULL,
 bundle_json MEDIUMTEXT NOT NULL,
 FOREIGN KEY (program_id) REFERENCES degree_programs(program_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE school_runtime_settings (
 setting_key VARCHAR(100) PRIMARY KEY,
 setting_value VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
''')
    result = '\n'.join(pieces)
    # 8.0 is required by the canonical generated columns/check constraints.
    if re.search(r'^\s*(?:USE\s|CREATE\s+DATABASE|DROP\s+DATABASE)', result, re.I | re.M):
        raise ValueError('Schema must never select or create a database')
    if '@buffalo.edu' in result or 'INSERT INTO approved_advisors' in result:
        raise ValueError('UB identity seed cannot be packaged')
    return '-- SCHOOL TABLES ONLY. MySQL 8.0. Apply through the school initializer; never import unprefixed.\n' + result
