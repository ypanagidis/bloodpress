-- What PostgreSQL needs to answer translated MySQL queries the way MySQL does.
-- Needs PostgreSQL 18, the first version whose LIKE works with collations that ignore case.
-- Connections use: SET search_path = public, mysql, pg_catalog
CREATE SCHEMA IF NOT EXISTS mysql;
SET search_path = public, mysql, pg_catalog;

-- Ignores case and accents, like utf8mb4_unicode_520_ci. Text columns are created with it.
CREATE COLLATION IF NOT EXISTS mysql.ci (provider = icu, locale = 'und-u-ks-level1', deterministic = false);

-- Numbers. MySQL reads the number a string starts with, and 0 when there is none.
CREATE OR REPLACE FUNCTION mysql.to_num(text) RETURNS numeric LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS
  $$ SELECT coalesce(substring($1 COLLATE "C" from '^\s*([-+]?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?)')::numeric, 0) $$;
CREATE OR REPLACE FUNCTION mysql.to_int(text) RETURNS bigint LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS
  $$ SELECT coalesce(substring($1 COLLATE "C" from '^\s*([-+]?\d+)')::numeric, 0)::bigint $$;

-- Comparing text with a number compares numbers.
DO $do$
DECLARE op record;
BEGIN
  FOR op IN SELECT * FROM (VALUES ('=', 'eq', '='), ('<>', 'ne', '<>'), ('<', 'lt', '>'), ('<=', 'le', '>='), ('>', 'gt', '<'), ('>=', 'ge', '<=')) AS o (sign, name, flipped) LOOP
    EXECUTE format('CREATE OR REPLACE FUNCTION mysql.%s(text, numeric) RETURNS boolean LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $f$ SELECT mysql.to_num($1) %s $2 $f$', op.name, op.sign);
    EXECUTE format('CREATE OR REPLACE FUNCTION mysql.%s(numeric, text) RETURNS boolean LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $f$ SELECT $1 %s mysql.to_num($2) $f$', op.name, op.sign);
    IF NOT EXISTS (SELECT FROM pg_operator WHERE oprname = op.sign AND oprnamespace = 'mysql'::regnamespace) THEN
      EXECUTE format('CREATE OPERATOR mysql.%s (leftarg = text, rightarg = numeric, function = mysql.%s, commutator = OPERATOR(mysql.%s))', op.sign, op.name, op.flipped);
      EXECUTE format('CREATE OPERATOR mysql.%s (leftarg = numeric, rightarg = text, function = mysql.%s, commutator = OPERATOR(mysql.%s))', op.sign, op.name, op.flipped);
    END IF;
  END LOOP;
  -- Whole-number columns get their own comparisons, which the planner can still answer from an index.
  FOR op IN SELECT o.*, t.kind FROM (VALUES ('=', 'eq'), ('<>', 'ne'), ('<', 'lt'), ('<=', 'le'), ('>', 'gt'), ('>=', 'ge')) AS o (sign, name), (VALUES ('bigint'), ('integer')) AS t (kind) LOOP
    EXECUTE format('CREATE OR REPLACE FUNCTION mysql.%s(%s, text) RETURNS boolean LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $f$ SELECT $1 OPERATOR(pg_catalog.%s) mysql.to_int($2) $f$', op.name, op.kind, op.sign);
    IF NOT EXISTS (SELECT FROM pg_operator WHERE oprname = op.sign AND oprnamespace = 'mysql'::regnamespace AND oprleft = op.kind::regtype) THEN
      EXECUTE format('CREATE OPERATOR mysql.%s (leftarg = %s, rightarg = text, function = mysql.%s)', op.sign, op.kind, op.name);
    END IF;
  END LOOP;
  IF NOT EXISTS (SELECT FROM pg_operator WHERE oprname = '+' AND oprnamespace = 'mysql'::regnamespace) THEN
    -- `ORDER BY meta_value + 0` is how WordPress sorts text as numbers.
    EXECUTE 'CREATE FUNCTION mysql.plus(text, numeric) RETURNS numeric LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $f$ SELECT mysql.to_num($1) + $2 $f$';
    EXECUTE 'CREATE OPERATOR mysql.+ (leftarg = text, rightarg = numeric, function = mysql.plus)';
  END IF;
  IF NOT EXISTS (SELECT FROM pg_operator WHERE oprname = '~*' AND oprnamespace = 'mysql'::regnamespace) THEN
    -- PostgreSQL has no regular expressions on collations that ignore case, so match on plain text.
    EXECUTE 'CREATE FUNCTION mysql.matches(text, text) RETURNS boolean LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $f$ SELECT ($1 COLLATE pg_catalog."default") OPERATOR(pg_catalog.~*) ($2 COLLATE pg_catalog."default") $f$';
    EXECUTE 'CREATE FUNCTION mysql.matches_not(text, text) RETURNS boolean LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $f$ SELECT NOT mysql.matches($1, $2) $f$';
    EXECUTE 'CREATE OPERATOR mysql.~* (leftarg = text, rightarg = text, function = mysql.matches)';
    EXECUTE 'CREATE OPERATOR mysql.!~* (leftarg = text, rightarg = text, function = mysql.matches_not)';
  END IF;
END $do$;

-- Dates are text such as '2026-12-24 17:00:00', because MySQL allows '0000-00-00 00:00:00' and
-- WordPress uses it as the default. Such text sorts and compares in date order.
CREATE OR REPLACE FUNCTION mysql.is_date(text) RETURNS boolean LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS
  $$ SELECT pg_input_is_valid($1, 'timestamp') $$;
CREATE OR REPLACE FUNCTION mysql.format_datetime(timestamp) RETURNS text LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS
  $$ SELECT to_char($1, 'YYYY-MM-DD HH24:MI:SS') $$;
CREATE OR REPLACE FUNCTION mysql.date(text) RETURNS text LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $$ SELECT substr($1, 1, 10) $$;
CREATE OR REPLACE FUNCTION mysql.time(text) RETURNS text LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS
  $$ SELECT CASE WHEN length($1) > 10 THEN substr($1, 12, 8) ELSE $1 END $$;
CREATE OR REPLACE FUNCTION mysql.datetime(text) RETURNS text LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS
  $$ SELECT CASE WHEN length($1) = 10 THEN $1 || ' 00:00:00' ELSE substr($1, 1, 19) END $$;
CREATE OR REPLACE FUNCTION mysql.year(text) RETURNS int LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $$ SELECT mysql.to_int(substr($1, 1, 4))::int $$;
CREATE OR REPLACE FUNCTION mysql.month(text) RETURNS int LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $$ SELECT mysql.to_int(substr($1, 6, 2))::int $$;
CREATE OR REPLACE FUNCTION mysql.dayofmonth(text) RETURNS int LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $$ SELECT mysql.to_int(substr($1, 9, 2))::int $$;
CREATE OR REPLACE FUNCTION mysql.day(text) RETURNS int LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $$ SELECT mysql.dayofmonth($1) $$;
CREATE OR REPLACE FUNCTION mysql.hour(text) RETURNS int LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $$ SELECT mysql.to_int(substr(mysql.time($1), 1, 2))::int $$;
CREATE OR REPLACE FUNCTION mysql.minute(text) RETURNS int LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $$ SELECT mysql.to_int(substr(mysql.time($1), 4, 2))::int $$;
CREATE OR REPLACE FUNCTION mysql.second(text) RETURNS int LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $$ SELECT mysql.to_int(substr(mysql.time($1), 7, 2))::int $$;
CREATE OR REPLACE FUNCTION mysql.dayofyear(text) RETURNS int LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS
  $$ SELECT CASE WHEN mysql.is_date($1) THEN extract(doy from $1::timestamp)::int END $$;
-- Sunday is 1 for DAYOFWEEK, and Monday is 0 for WEEKDAY.
CREATE OR REPLACE FUNCTION mysql.dayofweek(text) RETURNS int LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS
  $$ SELECT CASE WHEN mysql.is_date($1) THEN extract(dow from $1::timestamp)::int + 1 END $$;
CREATE OR REPLACE FUNCTION mysql.weekday(text) RETURNS int LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS
  $$ SELECT CASE WHEN mysql.is_date($1) THEN extract(isodow from $1::timestamp)::int - 1 END $$;
CREATE OR REPLACE FUNCTION mysql.date_add(text, numeric, text) RETURNS text LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS
  $$ SELECT CASE WHEN mysql.is_date($1) THEN mysql.format_datetime($1::timestamp + ($2::text || ' ' || CASE $3 WHEN 'quarter' THEN 'month' ELSE $3 END)::interval * CASE $3 WHEN 'quarter' THEN 3 ELSE 1 END) END $$;
CREATE OR REPLACE FUNCTION mysql.now() RETURNS text LANGUAGE sql STABLE AS $$ SELECT mysql.format_datetime(pg_catalog.now() AT TIME ZONE 'UTC') $$;
CREATE OR REPLACE FUNCTION mysql.utc_timestamp() RETURNS text LANGUAGE sql STABLE AS $$ SELECT mysql.now() $$;
CREATE OR REPLACE FUNCTION mysql.unix_timestamp() RETURNS bigint LANGUAGE sql STABLE AS $$ SELECT extract(epoch from pg_catalog.now())::bigint $$;
CREATE OR REPLACE FUNCTION mysql.unix_timestamp(text) RETURNS bigint LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS
  $$ SELECT CASE WHEN mysql.is_date($1) THEN extract(epoch from $1::timestamp)::bigint ELSE 0 END $$;

-- Text and choice
CREATE OR REPLACE FUNCTION mysql.field(text, VARIADIC text[]) RETURNS int LANGUAGE sql IMMUTABLE PARALLEL SAFE AS $$ SELECT coalesce(array_position($2, $1), 0) $$;
CREATE OR REPLACE FUNCTION mysql.field(numeric, VARIADIC numeric[]) RETURNS int LANGUAGE sql IMMUTABLE PARALLEL SAFE AS $$ SELECT coalesce(array_position($2, $1), 0) $$;
CREATE OR REPLACE FUNCTION mysql.concat(VARIADIC text[]) RETURNS text LANGUAGE sql IMMUTABLE PARALLEL SAFE AS
  $$ SELECT CASE WHEN array_position($1, NULL) IS NULL THEN array_to_string($1, '') END $$;
CREATE OR REPLACE FUNCTION mysql.char_length(text) RETURNS int LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $$ SELECT pg_catalog.char_length($1) $$;
-- LENGTH counts bytes in MySQL.
CREATE OR REPLACE FUNCTION mysql.length(text) RETURNS int LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $$ SELECT octet_length($1) $$;
CREATE OR REPLACE FUNCTION mysql.locate(text, text) RETURNS int LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $$ SELECT strpos(lower($2), lower($1)) $$;
CREATE OR REPLACE FUNCTION mysql.substring_index(text, text, int) RETURNS text LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS
  $$ SELECT CASE WHEN $3 >= 0 THEN array_to_string((string_to_array($1, $2))[1:$3], $2)
     ELSE array_to_string((string_to_array($1, $2))[greatest(1, cardinality(string_to_array($1, $2)) + $3 + 1):], $2) END $$;
CREATE OR REPLACE FUNCTION mysql.ifnull(anycompatible, anycompatible) RETURNS anycompatible LANGUAGE sql IMMUTABLE PARALLEL SAFE AS $$ SELECT coalesce($1, $2) $$;
CREATE OR REPLACE FUNCTION mysql."if"(boolean, anycompatible, anycompatible) RETURNS anycompatible LANGUAGE sql IMMUTABLE PARALLEL SAFE AS $$ SELECT CASE WHEN $1 THEN $2 ELSE $3 END $$;
CREATE OR REPLACE FUNCTION mysql.rand() RETURNS double precision LANGUAGE sql VOLATILE AS $$ SELECT random() $$;
-- The first id of the last insert, as in MySQL. The triggers below keep it.
CREATE OR REPLACE FUNCTION mysql.last_insert_id() RETURNS bigint LANGUAGE sql VOLATILE AS $$ SELECT coalesce(nullif(current_setting('mysql.insert_id', true), ''), '0')::bigint $$;
CREATE OR REPLACE FUNCTION mysql.database() RETURNS text LANGUAGE sql STABLE AS $$ SELECT current_database()::text $$;
CREATE OR REPLACE FUNCTION mysql.version() RETURNS text LANGUAGE sql STABLE AS $$ SELECT '8.0.0-bloodpress'::text $$;

-- AUTO_INCREMENT: an explicit id moves the counter on, and 0 or NULL asks for the next id.
CREATE OR REPLACE FUNCTION mysql.auto_increment() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE
  counter regclass := pg_get_serial_sequence(format('%I.%I', TG_TABLE_SCHEMA, TG_TABLE_NAME), TG_ARGV[0]);
  id bigint := (to_jsonb(NEW) ->> TG_ARGV[0])::bigint;
BEGIN
  IF coalesce(id, 0) = 0 THEN
    id := nextval(counter);
    NEW := jsonb_populate_record(NEW, jsonb_build_object(TG_ARGV[0], id));
  ELSIF id > coalesce(pg_sequence_last_value(counter), 0) THEN
    PERFORM setval(counter, id);
  END IF;
  IF current_setting('mysql.insert_id', true) = '' THEN PERFORM set_config('mysql.insert_id', id::text, false); END IF;
  RETURN NEW;
END $$;
CREATE OR REPLACE FUNCTION mysql.forget_insert_id() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  PERFORM set_config('mysql.insert_id', '', false);
  RETURN NULL;
END $$;

-- WordPress's installer asks for tables that may not exist and expects this error.
CREATE OR REPLACE FUNCTION mysql.table_id(name text) RETURNS oid LANGUAGE plpgsql STABLE AS $$
DECLARE id oid := (SELECT c.oid FROM pg_class c WHERE c.relname = table_id.name AND c.relnamespace = 'public'::regnamespace AND c.relkind = 'r');
BEGIN
  IF id IS NULL THEN RAISE EXCEPTION 'Table ''%.%'' doesn''t exist', current_database(), name USING ERRCODE = 'undefined_table'; END IF;
  RETURN id;
END $$;

-- The catalogue as DESCRIBE and SHOW print it. A column comment holds its MySQL type, then on a
-- second line its declared default.
CREATE OR REPLACE FUNCTION mysql.show_tables(pattern text) RETURNS TABLE ("Tables" text) LANGUAGE sql STABLE AS $$
  SELECT relname::text FROM pg_class WHERE relnamespace = 'public'::regnamespace AND relkind = 'r' AND relname::text LIKE pattern ORDER BY relname::text COLLATE "C" $$;

CREATE OR REPLACE FUNCTION mysql.show_columns(name text)
RETURNS TABLE ("Field" text, "Type" text, "Collation" text, "Null" text, "Key" text, "Default" text, "Extra" text, "Privileges" text, "Comment" text) LANGUAGE sql STABLE AS $$
  SELECT a.attname::text,
    split_part(d.note, E'\n', 1),
    CASE co.collname WHEN 'ci' THEN 'utf8mb4_unicode_520_ci' WHEN 'C' THEN CASE WHEN split_part(d.note, E'\n', 1) ~ '^(date|time)' THEN NULL ELSE 'utf8mb4_bin' END END,
    CASE WHEN a.attnotnull THEN 'NO' ELSE 'YES' END,
    coalesce((SELECT CASE WHEN count(*) = 0 THEN '' WHEN bool_or(i.indisprimary) THEN 'PRI' WHEN bool_or(i.indisunique AND i.indnatts = 1) THEN 'UNI' ELSE 'MUL' END
      FROM pg_index i WHERE i.indrelid = a.attrelid AND (i.indkey[0] = a.attnum OR (i.indisprimary AND a.attnum = ANY (i.indkey))
        OR (i.indkey[0] = 0 AND pg_get_indexdef(i.indexrelid, 1, true) LIKE '%left%' AND strpos(pg_get_indexdef(i.indexrelid, 1, true), a.attname) > 0))), ''),
    CASE WHEN strpos(d.note, E'\n') > 0 THEN substr(d.note, strpos(d.note, E'\n') + 1) END,
    CASE WHEN a.attidentity <> '' THEN 'auto_increment' ELSE '' END,
    'select,insert,update,references', ''
  FROM pg_attribute a
  LEFT JOIN pg_collation co ON co.oid = a.attcollation
  CROSS JOIN LATERAL (SELECT coalesce(col_description(a.attrelid, a.attnum), format_type(a.atttypid, a.atttypmod)) AS note) d
  WHERE a.attrelid = mysql.table_id(name) AND a.attnum > 0 AND NOT a.attisdropped
  ORDER BY a.attnum $$;

CREATE OR REPLACE FUNCTION mysql.show_index(name text)
RETURNS TABLE ("Table" text, "Non_unique" int, "Key_name" text, "Seq_in_index" int, "Column_name" text, "Sub_part" text, "Index_type" text) LANGUAGE sql STABLE AS $$
  SELECT name, CASE WHEN i.indisunique THEN 0 ELSE 1 END,
    CASE WHEN i.indisprimary THEN 'PRIMARY' ELSE substr(c.relname, length(name) + 2) END, k.n::int,
    coalesce(a.attname::text, substring(pg_get_indexdef(i.indexrelid, k.n::int, true) from '\((?:\()?"?([A-Za-z0-9_]+)')),
    substring(pg_get_indexdef(i.indexrelid, k.n::int, true) from ', (\d+)\)'), 'BTREE'
  FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid
  CROSS JOIN LATERAL unnest(i.indkey::int[]) WITH ORDINALITY AS k (attnum, n)
  LEFT JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = k.attnum AND k.attnum > 0
  WHERE i.indrelid = mysql.table_id(name)
  ORDER BY NOT i.indisprimary, i.indexrelid, k.n $$;

CREATE OR REPLACE FUNCTION mysql.show_variables(pattern text) RETURNS TABLE ("Variable_name" text, "Value" text) LANGUAGE sql STABLE AS $$
  SELECT * FROM (VALUES ('character_set_database', 'utf8mb4'), ('collation_database', 'utf8mb4_unicode_520_ci'), ('max_allowed_packet', '67108864'), ('sql_mode', '')) AS v (name, value) WHERE name LIKE pattern $$;

CREATE OR REPLACE FUNCTION mysql.variable(name text) RETURNS text LANGUAGE sql STABLE AS $$ SELECT coalesce((SELECT "Value" FROM mysql.show_variables(name)), '') $$;

CREATE OR REPLACE VIEW mysql."TABLES" AS
  SELECT current_database()::text COLLATE mysql.ci AS "TABLE_SCHEMA", c.relname::text COLLATE mysql.ci AS "TABLE_NAME", 'InnoDB'::text COLLATE mysql.ci AS "ENGINE",
    greatest(c.reltuples, 0)::bigint AS "TABLE_ROWS", pg_table_size(c.oid) AS "DATA_LENGTH", pg_indexes_size(c.oid) AS "INDEX_LENGTH",
    'utf8mb4_unicode_520_ci'::text COLLATE mysql.ci AS "TABLE_COLLATION"
  FROM pg_class c WHERE c.relnamespace = 'public'::regnamespace AND c.relkind = 'r';

CREATE OR REPLACE FUNCTION mysql.show_table_status(pattern text)
RETURNS TABLE ("Name" text, "Engine" text, "Rows" bigint, "Data_length" bigint, "Index_length" bigint, "Collation" text) LANGUAGE sql STABLE AS $$
  SELECT "TABLE_NAME", "ENGINE", "TABLE_ROWS", "DATA_LENGTH", "INDEX_LENGTH", "TABLE_COLLATION" FROM mysql."TABLES" WHERE "TABLE_NAME" LIKE pattern ORDER BY "TABLE_NAME" COLLATE "C" $$;
