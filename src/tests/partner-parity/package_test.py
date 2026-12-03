import importlib.util
from pathlib import Path
import re
import sys
import tempfile
import unittest

ROOT=Path(__file__).resolve().parents[3]
sys.path.insert(0,str(ROOT/'src/scripts/partner-parity'))
from schema import school_schema
from package import package, prepend_bootstrap

class PackageTests(unittest.TestCase):
    def test_schema_has_all_feature_tables_without_ub_identity_or_seed(self):
        s=school_schema(ROOT)
        tables=re.findall(r'CREATE TABLE(?: IF NOT EXISTS)?\s+`?(\w+)',s,re.I)
        self.assertEqual(len(tables),len(set(tables)),[t for t in tables if tables.count(t)>1])
        for table in ['users','students','advisor_profiles','courses','degree_programs','degree_program_builder','degree_program_admission_versions','school_account_links','school_runtime_settings','student_profile_extensions','student_flowsheet_snapshot_courses','student_degree_plan','advisor_schedules','appointment_requests','meeting_private_notes','meeting_summaries','interest_groups','interest_group_memberships','interest_group_membership_requests','interest_group_post_comments','interest_group_meetups','notifications','course_requisite_rules','todos','student_advisor_requests','student_advisor_relationships','interest_group_comment_likes','advisor_final_grades']:
            self.assertIn(table,tables)
        self.assertNotIn('@buffalo.edu',s)
        self.assertNotRegex(s,r"(?im)^\s*INSERT\s+INTO\s+(?:courses|users|students|approved_advisors)\b")
        self.assertNotRegex(s,r'(?im)^\s*USE\s')
        self.assertIn('block_index',s)
        self.assertNotIn('REFERENCES advisor_availability(slot_id)',s)
    def test_strict_types_stays_first(self):
        t=prepend_bootstrap('<?php\n// Existing header\n/* Preserve this comment */\ndeclare(strict_types=1);\nsession_start();','../../features/school-runtime/bootstrap.php')
        self.assertLess(t.index('declare'),t.index('require_once'))
    def test_existing_output_refused_without_deleting(self):
        with tempfile.TemporaryDirectory() as d:
            p=Path(d);(p/'keep').write_text('existing')
            with self.assertRaises(ValueError):package(p,'/team/',False)
            self.assertEqual((p/'keep').read_text(),'existing')
    def test_package_scopes_controllers_and_excludes_private_config(self):
        with tempfile.TemporaryDirectory() as d:
            p=Path(d)/'package';manifest=package(p,'/team/',False)
            self.assertEqual(set(manifest['schools']),{'buffalo-state','stony-brook','binghamton'})
            self.assertFalse(manifest['deploymentReady'])
            for key, counts in manifest['curriculumBundles'].items():
                self.assertTrue((p/'database/seed/partner-schools'/(key+'-2026.json')).is_file())
                self.assertGreater(counts['courses'],0)
            for name in ['backend/features/courses/course_catalog.php','backend/features/degree-programs/degree_programs.php','backend/controllers/partner-auth/login.php','backend/features/partner-auth/http.php','scripts/partner-parity/initialize-school.php','database/partner-parity/schools.sql']:
                self.assertTrue((p/name).is_file(),name)
            for key in manifest['schools']:
                backend=p/'schools'/key/'backend'
                self.assertIn("'school'=>'"+key+"'",(backend/'config/school_runtime.php').read_text())
                self.assertIn("central_backend",(backend/'config/database_information.php').read_text())
                self.assertIn('SchoolScopedPDO',(backend/'features/school-runtime/database.php').read_text())
                self.assertIn('bootstrap.php',(backend/'controllers/auth/session.php').read_text())
                self.assertFalse((backend/'config/school_databases.php').exists())
                self.assertFalse((backend/'controllers/partner-auth').exists())
                self.assertTrue((backend/'controllers/school-runtime/entry.php').exists())
    def test_bad_url_base_rejected(self):
        with tempfile.TemporaryDirectory() as d:
            with self.assertRaises(ValueError):package(Path(d)/'x','https://other.example/',False)

if __name__=='__main__':unittest.main()
