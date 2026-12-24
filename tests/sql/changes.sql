-- Schema changes and the rarer statements, one per line. tools/replay.mjs compares each answer with MySQL's.
CREATE TABLE t (id bigint(20) unsigned NOT NULL auto_increment, slug varchar(200) NOT NULL default '', body longtext, n int(11) default 3, PRIMARY KEY (id), KEY slug (slug(100)), KEY body (body(20)))
INSERT INTO t (slug, body, n) VALUES ('one', 'first body', 1), ('two', NULL, NULL), ('three', 'third', 30)
ALTER TABLE t DROP INDEX slug, ADD INDEX slug_n (slug(191), n)
SHOW INDEX FROM t
ALTER TABLE t ADD COLUMN price decimal(10,2) NOT NULL DEFAULT '1.50', ADD `flag` tinyint(1) NOT NULL
SELECT * FROM t ORDER BY id
ALTER TABLE t MODIFY body varchar(8) NOT NULL DEFAULT 'none'
ALTER TABLE t CHANGE `n` `amount` varchar(20) NULL DEFAULT NULL
DESCRIBE t
SELECT * FROM t ORDER BY id
ALTER TABLE t CHANGE amount amount int(11) NOT NULL DEFAULT 7
INSERT INTO t (slug) VALUES ('four')
SELECT id, slug, amount, body FROM t ORDER BY id
ALTER TABLE t DROP COLUMN flag, DROP INDEX body
ALTER TABLE t ADD UNIQUE KEY slug (slug)
INSERT INTO t (slug, amount) VALUES ('four', 5), ('five', 5) ON DUPLICATE KEY UPDATE amount = amount + VALUES(amount)
SELECT slug, amount FROM t ORDER BY id
SHOW INDEX FROM t
ALTER TABLE t DROP PRIMARY KEY, MODIFY id bigint(20) unsigned NOT NULL
ALTER TABLE t ADD PRIMARY KEY (id), MODIFY id bigint(20) unsigned NOT NULL AUTO_INCREMENT
INSERT INTO t (slug) VALUES ('six')
SELECT COUNT(*) AS n FROM t WHERE id > 4
ALTER TABLE t ALTER COLUMN amount SET DEFAULT '9'
INSERT INTO t (slug) VALUES ('seven')
SELECT slug, amount FROM t WHERE slug = 'SEVEN'
ALTER TABLE t ENGINE = InnoDB
CREATE TABLE IF NOT EXISTS t (id int, KEY id (id))
CREATE TABLE IF NOT EXISTS u (id bigint NOT NULL, t_id bigint, note varchar(50), changed datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (id))
CREATE TABLE IF NOT EXISTS w (id int(11) unsigned NOT NULL AUTO_INCREMENT, url mediumtext NOT NULL, state enum('on','off') NOT NULL DEFAULT 'on', PRIMARY KEY (id), KEY url (url(191)), KEY state (state))
SHOW INDEX FROM w
DROP TABLE w
DESCRIBE u
INSERT INTO u SET id = 1, t_id = 2, note = 'for two'
INSERT INTO u (id, t_id, note, changed) VALUES (2, 3, 'for three', '2001-02-03 04:05:06'), (3, 99, 'for none', '2001-02-03 04:05:06')
UPDATE u SET note = 'changed' WHERE id = 2
SELECT id, note, changed > '2020-01-01 00:00:00' AS is_new FROM u ORDER BY id
UPDATE t JOIN u ON u.t_id = t.id SET t.body = u.note, t.amount = 100
UPDATE t LEFT JOIN u ON u.t_id = t.id SET t.amount = -1 WHERE u.id IS NULL
SELECT id, slug, body, amount FROM t ORDER BY id
UPDATE t SET amount = 55 WHERE amount = -1 ORDER BY id DESC LIMIT 2
SELECT id, amount FROM t ORDER BY id
DELETE FROM t WHERE amount = 55 ORDER BY id LIMIT 1
SELECT id FROM t ORDER BY id
DELETE t, u FROM t JOIN u ON u.t_id = t.id WHERE u.id = 1
SELECT (SELECT COUNT(*) FROM t) AS t, (SELECT COUNT(*) FROM u) AS u
RENAME TABLE u TO a_table_with_a_name_that_is_long_enough_to_need_care
ALTER TABLE a_table_with_a_name_that_is_long_enough_to_need_care ADD KEY key_one_with_a_long_name (note), ADD KEY key_one_with_a_long_name_too (note, t_id)
SHOW INDEX FROM a_table_with_a_name_that_is_long_enough_to_need_care
ALTER TABLE a_table_with_a_name_that_is_long_enough_to_need_care RENAME TO v
ALTER TABLE v RENAME INDEX key_one_with_a_long_name TO short
ALTER TABLE v DROP KEY key_one_with_a_long_name_too
SHOW INDEX FROM v
SHOW TABLES
CREATE TABLE b (id bigint(20) unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, raw varbinary(40), label varchar(9) UNIQUE)
INSERT INTO b (raw, label) VALUES (0x00ff80c328, 'a')
DESCRIBE b
CREATE INDEX raw ON b (raw)
DROP INDEX raw ON b
SHOW INDEX FROM b
ALTER TABLE b ADD CONSTRAINT owner FOREIGN KEY (id) REFERENCES t (id) ON DELETE CASCADE
ALTER TABLE b DROP FOREIGN KEY owner
TRUNCATE b
SELECT amount, COUNT(*) AS n FROM t GROUP BY amount HAVING n > 1 ORDER BY amount
SELECT id, amount * 2 AS twice FROM t WHERE id > 0 HAVING twice > 10 ORDER BY id
SELECT DISTINCT slug FROM t WHERE id > 1 HAVING slug NOT LIKE 't%' ORDER BY slug LIMIT 3
SHOW VARIABLES WHERE Variable_name IN ('max_allowed_packet_nope')
INSERT INTO b (label) VALUES ('fresh')
SELECT id, label FROM b
SELECT id FROM t WHERE id > 0 ORDER BY id LIMIT 1 FOR UPDATE
SELECT MAX(id) AS top FROM t FOR UPDATE
SELECT GET_LOCK('x', 1) AS got, RELEASE_LOCK('x') AS gave, INET_NTOA(3232235777) AS ip, INET_ATON('10.0.0.1') AS n
WITH ranked AS (SELECT slug, ROW_NUMBER() OVER (PARTITION BY amount ORDER BY slug DESC) AS place FROM t) SELECT slug, place FROM ranked ORDER BY slug
SHOW CREATE TABLE t
CREATE TABLE m (id bigint NOT NULL AUTO_INCREMENT PRIMARY KEY, k varchar(20), val longtext)
INSERT INTO m (k, val) VALUES ('a', '10.50'), ('a', '2'), ('b', 'x'), ('b', NULL), ('c', '-3.25 kg')
SELECT k, SUM(val) AS total, AVG(val) AS mean FROM m GROUP BY k ORDER BY k
SELECT SUM(val) AS total FROM m WHERE id > 99
SELECT SUM(val) AS total, CONCAT(k, 'x') AS any FROM m WHERE k = 'a'
SELECT UPPER(k) AS up, COUNT(*) AS n, CONCAT('n', 1) AS one FROM m GROUP BY up ORDER BY up
SELECT k FROM m WHERE val > 2 ORDER BY id
UPDATE m SET val = val - 2.000000 WHERE id = 1
SELECT id, val, val + 1 AS more, val * 2 AS twice, 10 - val AS rest, val / 4 AS part FROM m WHERE id < 3 ORDER BY id
SELECT COALESCE(MAX(val), 0) AS top, COALESCE(SUM(id), 0) AS ids, IFNULL(MAX(k), 0) AS k, IF(COUNT(*) > 1, MAX(val), 0) AS chosen FROM m
SELECT YEAR('2026-05-04') AS y, COUNT(*) AS n, UPPER(k) AS up FROM m GROUP BY k ORDER BY UPPER(k)
SELECT table_name AS 'name', round((1024 / 1024), 2) 'size' FROM information_schema.TABLES WHERE table_name = 'm' ORDER BY name ASC
SELECT k FROM m WHERE val >= 2 AND val <= 11 ORDER BY id
SELECT '2026-01-31 10:00:00' + INTERVAL 1 MONTH AS later, DATE_ADD('2026-01-01', INTERVAL 2 DAY) AS d
START TRANSACTION
INSERT INTO m (k, val) VALUES ('t', '1')
SAVEPOINT here
INSERT INTO m (k, val) VALUES ('u', '2')
ROLLBACK TO SAVEPOINT here
COMMIT
SELECT k FROM m WHERE id > 5 ORDER BY id
SELECT (SELECT MAX(val) FROM m WHERE k = 'a') - (SELECT SUM(val) FROM m WHERE k = 'b') AS d, (SELECT SUM(val) FROM m WHERE k = 'a') >= '3' AS e, (SELECT MAX(val) FROM m) > (SELECT SUM(val) FROM m WHERE k = 'c') AS f
SELECT table_name AS 'name', engine AS 'engine' FROM information_schema.TABLES WHERE table_name = 'm' AND engine = 'InnoDB' ORDER BY name ASC, engine
SELECT 7 / 2 AS a, 1 / 3 AS b, 10 / 0 AS c, 7 DIV 2 AS d, id / 2 AS e, 10.50 / 4 AS f, COUNT(*) / 2 AS g, AVG(id) AS h, '9' / 2 AS i, 2 + 6 / 4 * 2 AS j FROM m WHERE id = 3 GROUP BY id
SELECT SUM(id) / COUNT(*) AS mean, ROUND(SUM(id) / 4, 1) AS r, CEILING(COUNT(*) / 2) AS pages FROM m
SELECT COUNT(*) AS n FROM m a INNER JOIN m b WHERE a.id < b.id
DELETE a FROM m a INNER JOIN m b WHERE a.k = b.k AND a.id > b.id
SELECT id FROM m ORDER BY id
DROP TABLE m
DROP TABLE IF EXISTS b, v
SHOW TABLES
