# Accounting BS 2026 program identity fix

The shared database currently has program_id=10 as **Accounting / Bachelor of Arts / 2027**, with one student and ten course links. Do not rename, delete, or reuse that record.

This replacement importer resolves the destination program using **Accounting / Bachelor of Science / 2026**, then uses the resolved program_id for every link, layout, requirement-slot query and write. The `program_id=10` fields in the CSV are treated only as historical input labels, not as the destination. It refuses to run if the correct degree program does not yet exist.

The correction does NOT create or modify a program. The team must approve creating the separate 2026 BS record and review which of the current ten BA-2027 course links and student assignments are actually appropriate. Do not automatically reassign the student or move/delete the ten links.

Use `php -l accounting_full_import.php` and `php accounting_full_import.php --validate-csv` first. A database dry run must use your existing private config and no `--apply`; it should fail safely until the correct degree program exists. SQL schema proposals must still be reviewed and backed up before any changes.
