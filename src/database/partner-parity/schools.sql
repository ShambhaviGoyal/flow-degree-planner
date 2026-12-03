-- Additive registry in the EXISTING database. No UB rows or tables are modified.
CREATE TABLE IF NOT EXISTS flow_partner_schools (
 school_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 school_name VARCHAR(100) NOT NULL,
 table_prefix VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 active TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO flow_partner_schools (school_key,school_name,table_prefix,active) VALUES
 ('buffalo-state','Buffalo State University','flow_bfs_',0),
 ('stony-brook','Stony Brook University','flow_sbu_',0),
 ('binghamton','Binghamton University','flow_bing_',0);
