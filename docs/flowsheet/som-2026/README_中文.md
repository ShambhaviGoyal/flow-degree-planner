# Flow — UB School of Management 本科项目目录（2026 年 10 月查证）

## 文件
- `SOM_2026_official_program_inventory.csv`：官网确认的 4 个本科主修、8 个 BSBA Concentration、General Management 选项、6 个官网列出的 Minor、5 条 4+1 组合学位路径；另外将 Economics BA 标成 School of Management 之外的专业。
- `flow_readonly_audit.sql`：只读清点现有数据库专业及 linked/placed course 数量。

**注意**：CSV 是项目目录和导入规划，不是完整 2026 毕业必修课程清单。每个 2026 catalog year's exact core, elective choice and prerequisite rules must be verified with the Undergraduate Catalog and advisor before DB writes. Catalog official detail pages may limit automated access. Do not invent credit totals or label every listed elective as mandatory.

## 已知本项目状态
- Economics BA: `program_id=6`; dry run predicts 4 core courses/12 mapped credits; no writes yet.
- Business Administration BS: `program_id=9` on existing sample; 10 mapped courses/32 credits as previously tested, NOT a 120-credit degree audit.
- Others: program IDs and actual data coverage must be determined via the included read-only query.
- Catalog year (2026) is NOT academic standing (Freshman), entry year, or graduation credit count.

## 下一步
1. Ask PM/DB owner to approve 2026 catalog scope and backup shared MySQL DB.
2. Only after backup and explicit approval, use the existing **Economics-only** seed script with `--apply --confirm-program-id=6 --ack-backup`. It writes only the four fixed ECO cores and suggested illustrative terms, not the 120-credit plan.
3. Query the Economics preview API while signed in as test student; expect `requirementCount=4` and 12 mapped credits after write.
4. Use the read-only audit for Accounting, BA, Finance, ITM. Build structured major+concentration/elective groups and seed each verified program separately.
5. Keep existing #115 PR #59 and #114 PR #58 under review; DB changes are not in either PHP-only PR.

Sources: 
- https://management.buffalo.edu/degree-programs/undergraduate.html
- https://management.buffalo.edu/degree-programs/undergraduate/majors/business-administration.html
- https://management.buffalo.edu/degree-programs/undergraduate/majors/finance.html
- https://management.buffalo.edu/degree-programs/undergraduate/majors/accounting.html
- https://management.buffalo.edu/degree-programs/undergraduate/majors/information-technology-management.html
- https://management.buffalo.edu/degree-programs/undergraduate/majors/bsms-bachelors-masters-science-4-plus-1.html
- https://arts-sciences.buffalo.edu/economics/undergraduate/ba-degree.html
