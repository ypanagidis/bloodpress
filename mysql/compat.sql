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
    -- Naming a commutator makes an empty operator of that name, so only one with a function counts.
    IF NOT EXISTS (SELECT FROM pg_operator WHERE oprname = op.sign AND oprnamespace = 'mysql'::regnamespace AND oprleft = 'text'::regtype AND oprright = 'numeric'::regtype AND oprcode <> 0) THEN
      EXECUTE format('CREATE OPERATOR mysql.%s (leftarg = text, rightarg = numeric, function = mysql.%s, commutator = OPERATOR(mysql.%s))', op.sign, op.name, op.flipped);
    END IF;
    IF NOT EXISTS (SELECT FROM pg_operator WHERE oprname = op.sign AND oprnamespace = 'mysql'::regnamespace AND oprleft = 'numeric'::regtype AND oprright = 'text'::regtype AND oprcode <> 0) THEN
      EXECUTE format('CREATE OPERATOR mysql.%s (leftarg = numeric, rightarg = text, function = mysql.%s, commutator = OPERATOR(mysql.%s))', op.sign, op.name, op.flipped);
    END IF;
  END LOOP;
  -- MySQL divides whole numbers to a decimal with 4 more places, and by zero to NULL. These come
  -- before PostgreSQL's own, because the schema stands first in the search path.
  FOR op IN SELECT * FROM (VALUES ('bigint', 'bigint'), ('bigint', 'integer'), ('integer', 'bigint'), ('integer', 'integer'), ('numeric', 'numeric')) AS t (a, b) LOOP
    IF NOT EXISTS (SELECT FROM pg_operator WHERE oprname = '/' AND oprnamespace = 'mysql'::regnamespace AND oprleft = op.a::regtype AND oprright = op.b::regtype) THEN
      EXECUTE format('CREATE OR REPLACE FUNCTION mysql.over(%s, %s) RETURNS numeric LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $f$ SELECT round($1::numeric OPERATOR(pg_catalog./) nullif($2::numeric, 0), scale($1::numeric) + 4) $f$', op.a, op.b);
      EXECUTE format('CREATE OPERATOR mysql./ (leftarg = %s, rightarg = %s, function = mysql.over)', op.a, op.b);
    END IF;
  END LOOP;
  IF NOT EXISTS (SELECT FROM pg_operator WHERE oprname = '/' AND oprnamespace = 'mysql'::regnamespace AND oprleft = 'double precision'::regtype AND oprright = 'double precision'::regtype) THEN
    CREATE OR REPLACE FUNCTION mysql.over(double precision, double precision) RETURNS double precision LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $f$ SELECT $1 OPERATOR(pg_catalog./) nullif($2, 0) $f$;
    CREATE OPERATOR mysql./ (leftarg = double precision, rightarg = double precision, function = mysql.over);
  END IF;
  -- Sums over text are doubles.
  FOR op IN SELECT o.*, t.a, t.b FROM (VALUES ('=', 'eq'), ('<>', 'ne'), ('<', 'lt'), ('<=', 'le'), ('>', 'gt'), ('>=', 'ge')) AS o (sign, name), (VALUES ('text', 'double precision'), ('double precision', 'text')) AS t (a, b) LOOP
    IF NOT EXISTS (SELECT FROM pg_operator WHERE oprname = op.sign AND oprnamespace = 'mysql'::regnamespace AND oprleft = op.a::regtype AND oprright = op.b::regtype AND oprcode <> 0) THEN
      EXECUTE format('CREATE OR REPLACE FUNCTION mysql.%s(%s, %s) RETURNS boolean LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $f$ SELECT %s %s %s $f$', op.name, op.a, op.b,
        CASE op.a WHEN 'text' THEN 'mysql.to_num($1)::double precision' ELSE '$1' END, op.sign, CASE op.b WHEN 'text' THEN 'mysql.to_num($2)::double precision' ELSE '$2' END);
      EXECUTE format('CREATE OPERATOR mysql.%s (leftarg = %s, rightarg = %s, function = mysql.%s)', op.sign, op.a, op.b, op.name);
    END IF;
  END LOOP;
  -- Whole-number columns get their own comparisons, which the planner can still answer from an index.
  FOR op IN SELECT o.*, t.kind FROM (VALUES ('=', 'eq'), ('<>', 'ne'), ('<', 'lt'), ('<=', 'le'), ('>', 'gt'), ('>=', 'ge')) AS o (sign, name), (VALUES ('bigint'), ('integer')) AS t (kind) LOOP
    EXECUTE format('CREATE OR REPLACE FUNCTION mysql.%s(%s, text) RETURNS boolean LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $f$ SELECT $1 OPERATOR(pg_catalog.%s) mysql.to_int($2) $f$', op.name, op.kind, op.sign);
    IF NOT EXISTS (SELECT FROM pg_operator WHERE oprname = op.sign AND oprnamespace = 'mysql'::regnamespace AND oprleft = op.kind::regtype) THEN
      EXECUTE format('CREATE OPERATOR mysql.%s (leftarg = %s, rightarg = text, function = mysql.%s)', op.sign, op.kind, op.name);
    END IF;
  END LOOP;
  -- Arithmetic with text is in doubles, so 7 - 2.000000 is 5. `ORDER BY meta_value + 0` is how WordPress sorts text as numbers.
  DROP OPERATOR IF EXISTS mysql.+ (text, numeric);
  DROP FUNCTION IF EXISTS mysql.plus(text, numeric);
  FOR op IN SELECT o.*, t.a, t.b FROM (VALUES ('+', 'plus'), ('-', 'minus'), ('*', 'times'), ('/', 'over')) AS o (sign, name), (VALUES ('text', 'numeric'), ('numeric', 'text'), ('text', 'double precision'), ('double precision', 'text'), ('text', 'text')) AS t (a, b) LOOP
    IF NOT EXISTS (SELECT FROM pg_operator WHERE oprname = op.sign AND oprnamespace = 'mysql'::regnamespace AND oprleft = op.a::regtype AND oprright = op.b::regtype AND oprcode <> 0) THEN
      EXECUTE format('CREATE OR REPLACE FUNCTION mysql.%s(%s, %s) RETURNS double precision LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $f$ SELECT (%s OPERATOR(pg_catalog.%s) %s)::double precision $f$', op.name || '_text', op.a, op.b,
        CASE op.a WHEN 'text' THEN CASE op.b WHEN 'double precision' THEN 'mysql.to_num($1)::double precision' ELSE 'mysql.to_num($1)' END ELSE '$1' END, op.sign, format(CASE op.sign WHEN '/' THEN 'nullif(%s, 0)' ELSE '%s' END, CASE op.b WHEN 'text' THEN CASE op.a WHEN 'double precision' THEN 'mysql.to_num($2)::double precision' ELSE 'mysql.to_num($2)' END ELSE '$2' END));
      EXECUTE format('CREATE OPERATOR mysql.%s (leftarg = %s, rightarg = %s, function = mysql.%s)', op.sign, op.a, op.b, op.name || '_text');
    END IF;
  END LOOP;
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
  $$ SELECT CASE WHEN mysql.is_date($1) THEN
    -- A date stays a date when it moves by whole days.
    left(mysql.format_datetime($1::timestamp + ($2::text || ' ' || CASE $3 WHEN 'quarter' THEN 'month' ELSE $3 END)::interval * CASE $3 WHEN 'quarter' THEN 3 ELSE 1 END),
      CASE WHEN length($1) <= 10 AND $3 NOT IN ('second', 'minute', 'hour') THEN 10 ELSE 26 END) END $$;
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

-- Sums over text add the numbers it starts with. MySQL answers with a double, so 10.50 prints as 10.5.
CREATE OR REPLACE FUNCTION mysql.add_text(numeric, text) RETURNS numeric LANGUAGE sql IMMUTABLE PARALLEL SAFE AS
  $$ SELECT CASE WHEN $2 IS NULL THEN $1 ELSE coalesce($1, 0) + mysql.to_num($2) END $$;
CREATE OR REPLACE FUNCTION mysql.as_double(numeric) RETURNS double precision LANGUAGE sql IMMUTABLE PARALLEL SAFE AS $$ SELECT $1::double precision $$;
CREATE OR REPLACE AGGREGATE mysql.sum(text) (SFUNC = mysql.add_text, STYPE = numeric, FINALFUNC = mysql.as_double);
CREATE OR REPLACE FUNCTION mysql.add_text_counted(numeric[], text) RETURNS numeric[] LANGUAGE sql IMMUTABLE PARALLEL SAFE AS
  $$ SELECT CASE WHEN $2 IS NULL THEN $1 ELSE ARRAY[$1[1] + mysql.to_num($2), $1[2] + 1] END $$;
CREATE OR REPLACE FUNCTION mysql.mean(numeric[]) RETURNS double precision LANGUAGE sql IMMUTABLE PARALLEL SAFE AS $$ SELECT ($1[1] / nullif($1[2], 0))::double precision $$;
CREATE OR REPLACE AGGREGATE mysql.avg(text) (SFUNC = mysql.add_text_counted, STYPE = numeric[], INITCOND = '{0,0}', FINALFUNC = mysql.mean);

-- Averages have 4 more places than what they average.
CREATE OR REPLACE FUNCTION mysql.add_counted(numeric[], numeric) RETURNS numeric[] LANGUAGE sql IMMUTABLE PARALLEL SAFE AS
  $$ SELECT CASE WHEN $2 IS NULL THEN $1 ELSE ARRAY[$1[1] + $2, $1[2] + 1] END $$;
CREATE OR REPLACE FUNCTION mysql.add_counted(numeric[], bigint) RETURNS numeric[] LANGUAGE sql IMMUTABLE PARALLEL SAFE AS $$ SELECT mysql.add_counted($1, $2::numeric) $$;
CREATE OR REPLACE FUNCTION mysql.exact_mean(numeric[]) RETURNS numeric LANGUAGE sql IMMUTABLE PARALLEL SAFE AS
  $$ SELECT round($1[1] OPERATOR(pg_catalog./) nullif($1[2], 0), scale($1[1]) + 4) $$;
CREATE OR REPLACE AGGREGATE mysql.avg(numeric) (SFUNC = mysql.add_counted, STYPE = numeric[], INITCOND = '{0,0}', FINALFUNC = mysql.exact_mean);
CREATE OR REPLACE AGGREGATE mysql.avg(bigint) (SFUNC = mysql.add_counted, STYPE = numeric[], INITCOND = '{0,0}', FINALFUNC = mysql.exact_mean);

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

-- WordPress's installer asks for tables that may not exist and expects this error. It is volatile so
-- that it sees a table which the same block has just created.
CREATE OR REPLACE FUNCTION mysql.table_id(name text) RETURNS oid LANGUAGE plpgsql VOLATILE AS $$
DECLARE id oid := (SELECT c.oid FROM pg_class c WHERE c.relname = table_id.name AND c.relnamespace = 'public'::regnamespace AND c.relkind = 'r');
BEGIN
  IF id IS NULL THEN RAISE EXCEPTION 'Table ''%.%'' doesn''t exist', current_database(), name USING ERRCODE = 'undefined_table'; END IF;
  RETURN id;
END $$;

-- Indexes. Their names are unique to a table in MySQL and to a schema in PostgreSQL, which also cuts
-- names after 63 bytes. A key is called table.key, or a hash of that with the key in a comment.
CREATE OR REPLACE FUNCTION mysql.key_name(tbl text, id oid) RETURNS text LANGUAGE sql VOLATILE AS $$
  SELECT CASE WHEN i.indisprimary THEN 'PRIMARY' ELSE coalesce(obj_description(id, 'pg_class'), substr(c.relname, length(tbl) + 2)) END
  FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid WHERE i.indexrelid = id $$;
CREATE OR REPLACE FUNCTION mysql.key_id(tbl text, key text) RETURNS oid LANGUAGE plpgsql VOLATILE AS $$
DECLARE id oid := (SELECT i.indexrelid FROM pg_index i WHERE i.indrelid = mysql.table_id(tbl) AND lower(mysql.key_name(tbl, i.indexrelid)) = lower(key));
BEGIN
  IF id IS NULL THEN RAISE EXCEPTION 'Can''t DROP ''%''; check that column/key exists', key USING ERRCODE = 'undefined_object'; END IF;
  RETURN id;
END $$;
CREATE OR REPLACE FUNCTION mysql.stored_key(tbl text, key text) RETURNS text LANGUAGE sql IMMUTABLE AS $$
  SELECT CASE WHEN octet_length(tbl || '.' || key) <= 63 THEN tbl || '.' || key ELSE left(regexp_replace(tbl, '[^ -~]', '', 'g'), 30) || '.' || md5(tbl || '.' || key) END $$;
CREATE OR REPLACE PROCEDURE mysql.add_index(tbl text, key text, is_unique boolean, names text[], sizes int[]) LANGUAGE plpgsql AS $$
DECLARE parts text := ''; stored text := mysql.stored_key(tbl, key); kind oid;
BEGIN
  FOR i IN 1..cardinality(names) LOOP
    SELECT atttypid INTO kind FROM pg_attribute WHERE attrelid = mysql.table_id(tbl) AND attname = names[i] AND NOT attisdropped;
    IF NOT FOUND THEN RAISE EXCEPTION 'Key column ''%'' doesn''t exist in table', names[i] USING ERRCODE = 'undefined_column'; END IF;
    -- Only text without a limit can be too long to index whole. The others serve more queries whole.
    parts := parts || CASE WHEN i > 1 THEN ', ' ELSE '' END || CASE WHEN sizes[i] > 0 AND kind = 'text'::regtype THEN format('left(%I, %s)', names[i], sizes[i]) ELSE quote_ident(names[i]) END;
  END LOOP;
  IF EXISTS (SELECT FROM pg_index i WHERE i.indrelid = mysql.table_id(tbl) AND lower(mysql.key_name(tbl, i.indexrelid)) = lower(key)) THEN
    RAISE EXCEPTION 'Duplicate key name ''%''', key USING ERRCODE = 'duplicate_object';
  END IF;
  EXECUTE format('CREATE %s INDEX %I ON %I (%s)', CASE WHEN is_unique THEN 'UNIQUE' ELSE '' END, stored, tbl, parts);
  IF stored <> tbl || '.' || key THEN EXECUTE format('COMMENT ON INDEX %I IS %L', stored, key); END IF;
END $$;
CREATE OR REPLACE PROCEDURE mysql.drop_index(tbl text, key text) LANGUAGE plpgsql AS $$
DECLARE id oid := mysql.key_id(tbl, key); owner text := (SELECT conname FROM pg_constraint WHERE conindid = id AND contype IN ('p', 'u'));
BEGIN
  IF owner IS NULL THEN EXECUTE format('DROP INDEX %s', id::regclass);
  ELSE EXECUTE format('ALTER TABLE %I DROP CONSTRAINT %I', tbl, owner); END IF;
END $$;
CREATE OR REPLACE PROCEDURE mysql.rename_index(tbl text, key text, renamed text) LANGUAGE plpgsql AS $$
DECLARE stored text := mysql.stored_key(tbl, renamed); id oid := mysql.key_id(tbl, key);
BEGIN
  EXECUTE format('ALTER INDEX %s RENAME TO %I', id::regclass, stored);
  EXECUTE format('COMMENT ON INDEX %I IS %s', stored, CASE WHEN stored <> tbl || '.' || renamed THEN quote_literal(renamed) ELSE 'NULL' END);
END $$;
CREATE OR REPLACE PROCEDURE mysql.rename_table(tbl text, renamed text) LANGUAGE plpgsql AS $$
DECLARE k record;
BEGIN
  FOR k IN SELECT i.indexrelid AS id, mysql.key_name(tbl, i.indexrelid) AS key FROM pg_index i WHERE i.indrelid = mysql.table_id(tbl) AND NOT i.indisprimary LOOP
    EXECUTE format('ALTER INDEX %s RENAME TO %I', k.id::regclass, mysql.stored_key(renamed, k.key));
    EXECUTE format('COMMENT ON INDEX %I IS %s', mysql.stored_key(renamed, k.key), CASE WHEN mysql.stored_key(renamed, k.key) <> renamed || '.' || k.key THEN quote_literal(k.key) ELSE 'NULL' END);
  END LOOP;
  EXECUTE format('ALTER TABLE %I RENAME TO %I', tbl, renamed);
END $$;

-- Columns
CREATE OR REPLACE FUNCTION mysql.touch() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF to_jsonb(NEW) ->> TG_ARGV[0] IS NOT DISTINCT FROM to_jsonb(OLD) ->> TG_ARGV[0] THEN
    NEW := jsonb_populate_record(NEW, jsonb_build_object(TG_ARGV[0], mysql.now()));
  END IF;
  RETURN NEW;
END $$;
CREATE OR REPLACE PROCEDURE mysql.touch_on_update(tbl text, col text) LANGUAGE plpgsql AS $$
BEGIN
  EXECUTE format('CREATE OR REPLACE TRIGGER %I BEFORE UPDATE ON %I FOR EACH ROW EXECUTE FUNCTION mysql.touch(%L)', left('mysql_touch.' || col, 63), tbl, col);
END $$;
CREATE OR REPLACE PROCEDURE mysql.count_up(tbl text, col text) LANGUAGE plpgsql AS $$
BEGIN
  EXECUTE format('CREATE OR REPLACE TRIGGER mysql_insert_id BEFORE INSERT ON %I FOR EACH STATEMENT EXECUTE FUNCTION mysql.forget_insert_id()', tbl);
  EXECUTE format('CREATE OR REPLACE TRIGGER mysql_auto_increment BEFORE INSERT ON %I FOR EACH ROW EXECUTE FUNCTION mysql.auto_increment(%L)', tbl, col);
END $$;
CREATE OR REPLACE PROCEDURE mysql.count_from(tbl text, start bigint) LANGUAGE plpgsql AS $$
DECLARE col text := (SELECT attname FROM pg_attribute WHERE attrelid = mysql.table_id(tbl) AND attidentity <> ''); top bigint;
BEGIN
  IF col IS NULL THEN RETURN; END IF;
  EXECUTE format('SELECT coalesce(max(%I), 0) + 1 FROM %I', col, tbl) INTO top;
  PERFORM setval(pg_get_serial_sequence(quote_ident(tbl), col), greatest(start, top), false);
END $$;
CREATE OR REPLACE PROCEDURE mysql.rename_column(tbl text, col text, renamed text) LANGUAGE plpgsql AS $$
DECLARE counts boolean; touched text := left('mysql_touch.' || col, 63);
BEGIN
  SELECT attidentity <> '' INTO counts FROM pg_attribute WHERE attrelid = mysql.table_id(tbl) AND attname = col AND NOT attisdropped;
  IF NOT FOUND THEN RAISE EXCEPTION 'Unknown column ''%'' in ''%''', col, tbl USING ERRCODE = 'undefined_column'; END IF;
  IF col = renamed THEN RETURN; END IF;
  EXECUTE format('ALTER TABLE %I RENAME COLUMN %I TO %I', tbl, col, renamed);
  IF counts THEN CALL mysql.count_up(tbl, renamed); END IF;
  IF EXISTS (SELECT FROM pg_trigger WHERE tgrelid = mysql.table_id(tbl) AND tgname = touched) THEN
    EXECUTE format('DROP TRIGGER %I ON %I', touched, tbl);
    CALL mysql.touch_on_update(tbl, renamed);
  END IF;
END $$;
-- What MODIFY and CHANGE do. Values that do not fit the new type are read the way MySQL reads them.
CREATE OR REPLACE PROCEDURE mysql.change_column(tbl text, col text, renamed text, kind text, value text, zero text, is_required boolean, counts boolean) LANGUAGE plpgsql AS $$
DECLARE counted boolean; text_value text := format('%I::text', renamed); is_key boolean;
BEGIN
  CALL mysql.rename_column(tbl, col, renamed);
  EXECUTE format('DROP TRIGGER IF EXISTS %I ON %I', left('mysql_touch.' || renamed, 63), tbl);
  SELECT attidentity <> '', EXISTS (SELECT FROM pg_index WHERE indrelid = attrelid AND indisprimary AND attnum = ANY (indkey)) INTO counted, is_key
    FROM pg_attribute WHERE attrelid = mysql.table_id(tbl) AND attname = renamed;
  IF counted AND counts THEN RETURN; END IF;
  IF counted THEN
    EXECUTE format('ALTER TABLE %I ALTER COLUMN %I DROP IDENTITY', tbl, renamed);
    EXECUTE format('DROP TRIGGER mysql_insert_id ON %I; DROP TRIGGER mysql_auto_increment ON %I', tbl, tbl);
  ELSE
    EXECUTE format('ALTER TABLE %I ALTER COLUMN %I DROP DEFAULT', tbl, renamed);
  END IF;
  EXECUTE format('ALTER TABLE %I ALTER COLUMN %I TYPE %s USING %s', tbl, renamed, kind, CASE
    WHEN kind = 'bigint' THEN format('mysql.to_int(%s)', text_value)
    WHEN kind LIKE 'double%' OR kind LIKE 'numeric%' THEN format('mysql.to_num(%s)::%s', text_value, kind)
    ELSE format('(%s)::%s', text_value, kind) END);
  IF is_required OR counts THEN
    EXECUTE format('UPDATE %I SET %I = %s WHERE %I IS NULL', tbl, renamed, zero, renamed);
    EXECUTE format('ALTER TABLE %I ALTER COLUMN %I SET NOT NULL', tbl, renamed);
  ELSIF NOT is_key THEN
    EXECUTE format('ALTER TABLE %I ALTER COLUMN %I DROP NOT NULL', tbl, renamed);
  END IF;
  IF counts THEN
    EXECUTE format('ALTER TABLE %I ALTER COLUMN %I ADD GENERATED BY DEFAULT AS IDENTITY', tbl, renamed);
    CALL mysql.count_from(tbl, 1);
  ELSIF value <> '' OR is_required THEN
    EXECUTE format('ALTER TABLE %I ALTER COLUMN %I SET DEFAULT %s', tbl, renamed, CASE WHEN value <> '' THEN value ELSE zero END);
  END IF;
END $$;
CREATE OR REPLACE PROCEDURE mysql.change_default(tbl text, col text, value text) LANGUAGE plpgsql AS $$
DECLARE note text := (SELECT split_part(col_description(attrelid, attnum), E'\n', 1) FROM pg_attribute WHERE attrelid = mysql.table_id(tbl) AND attname = col);
BEGIN
  IF value = '' THEN
    EXECUTE format('ALTER TABLE %I ALTER COLUMN %I DROP DEFAULT', tbl, col);
  ELSE
    EXECUTE format('ALTER TABLE %I ALTER COLUMN %I SET DEFAULT %s', tbl, col, value);
    note := note || E'\n' || trim(BOTH '''' FROM value);
  END IF;
  EXECUTE format('COMMENT ON COLUMN %I.%I IS %L', tbl, col, note);
END $$;

-- The catalogue as DESCRIBE and SHOW print it. A column comment holds its MySQL type, then on a
-- second line its declared default.
CREATE OR REPLACE FUNCTION mysql.show_tables(pattern text) RETURNS TABLE ("Tables" text) LANGUAGE sql STABLE AS $$
  SELECT relname::text FROM pg_class WHERE relnamespace = 'public'::regnamespace AND relkind = 'r' AND relname::text LIKE pattern ORDER BY relname::text COLLATE "C" $$;

CREATE OR REPLACE FUNCTION mysql.show_columns(name text)
RETURNS TABLE ("Field" text, "Type" text, "Collation" text, "Null" text, "Key" text, "Default" text, "Extra" text, "Privileges" text, "Comment" text) LANGUAGE sql STABLE AS $$
  SELECT a.attname::text,
    split_part(d.note, E'\n', 1),
    CASE co.collname WHEN 'ci' THEN 'utf8mb4_unicode_520_ci' WHEN 'C' THEN CASE WHEN split_part(d.note, E'\n', 1) ~ '^(date|time|binary|varbinary|[a-z]*blob)' THEN NULL ELSE 'utf8mb4_bin' END END,
    CASE WHEN a.attnotnull THEN 'NO' ELSE 'YES' END,
    coalesce((SELECT CASE WHEN count(*) = 0 THEN '' WHEN bool_or(i.indisprimary) THEN 'PRI' WHEN bool_or(i.indisunique AND i.indnatts = 1) THEN 'UNI' ELSE 'MUL' END
      FROM pg_index i WHERE i.indrelid = a.attrelid AND (i.indkey[0] = a.attnum OR (i.indisprimary AND a.attnum = ANY (i.indkey))
        OR (i.indkey[0] = 0 AND pg_get_indexdef(i.indexrelid, 1, true) LIKE '%left%' AND strpos(pg_get_indexdef(i.indexrelid, 1, true), a.attname) > 0))), ''),
    CASE WHEN strpos(d.note, E'\n') > 0 THEN substr(d.note, strpos(d.note, E'\n') + 1) END,
    CASE WHEN a.attidentity <> '' THEN 'auto_increment'
      ELSE concat_ws(' ', CASE WHEN d.note LIKE E'%\nCURRENT_TIMESTAMP' THEN 'DEFAULT_GENERATED' END,
        CASE WHEN EXISTS (SELECT FROM pg_trigger g WHERE g.tgrelid = a.attrelid AND g.tgname = left('mysql_touch.' || a.attname, 63)) THEN 'on update CURRENT_TIMESTAMP' END) END,
    'select,insert,update,references', ''
  FROM pg_attribute a
  LEFT JOIN pg_collation co ON co.oid = a.attcollation
  CROSS JOIN LATERAL (SELECT coalesce(col_description(a.attrelid, a.attnum), format_type(a.atttypid, a.atttypmod)) AS note) d
  WHERE a.attrelid = mysql.table_id(name) AND a.attnum > 0 AND NOT a.attisdropped
  ORDER BY a.attnum $$;

CREATE OR REPLACE FUNCTION mysql.show_index(name text)
RETURNS TABLE ("Table" text, "Non_unique" int, "Key_name" text, "Seq_in_index" int, "Column_name" text, "Sub_part" text, "Index_type" text) LANGUAGE sql STABLE AS $$
  SELECT name, CASE WHEN i.indisunique THEN 0 ELSE 1 END,
    mysql.key_name(name, i.indexrelid), k.n::int,
    coalesce(a.attname::text, substring(pg_get_indexdef(i.indexrelid, k.n::int, true) from '\((?:\()?"?([A-Za-z0-9_]+)')),
    substring(pg_get_indexdef(i.indexrelid, k.n::int, true) from ', (\d+)\)'), 'BTREE'
  FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid
  CROSS JOIN LATERAL unnest(i.indkey::int[]) WITH ORDINALITY AS k (attnum, n)
  LEFT JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = k.attnum AND k.attnum > 0
  WHERE i.indrelid = mysql.table_id(name)
  ORDER BY NOT i.indisprimary, NOT i.indisunique, i.indexrelid, k.n $$;

CREATE OR REPLACE FUNCTION mysql.show_variables(pattern text) RETURNS TABLE ("Variable_name" text, "Value" text) LANGUAGE sql STABLE AS $$
  SELECT * FROM (VALUES ('character_set_database', 'utf8mb4'), ('collation_database', 'utf8mb4_unicode_520_ci'), ('max_allowed_packet', '67108864'), ('max_connections', current_setting('max_connections')), ('version', '8.0.0-bloodpress'), ('sql_mode', '')) AS v (name, value) WHERE name LIKE pattern $$;

CREATE OR REPLACE FUNCTION mysql.variable(name text) RETURNS text LANGUAGE sql STABLE AS $$ SELECT coalesce((SELECT "Value" FROM mysql.show_variables(name)), '') $$;

CREATE OR REPLACE VIEW mysql."TABLES" AS
  SELECT current_database()::text COLLATE mysql.ci AS "TABLE_SCHEMA", c.relname::text COLLATE mysql.ci AS "TABLE_NAME", 'InnoDB'::text COLLATE mysql.ci AS "ENGINE",
    greatest(c.reltuples, 0)::bigint AS "TABLE_ROWS", pg_table_size(c.oid) AS "DATA_LENGTH", pg_indexes_size(c.oid) AS "INDEX_LENGTH",
    'utf8mb4_unicode_520_ci'::text COLLATE mysql.ci AS "TABLE_COLLATION"
  FROM pg_class c WHERE c.relnamespace = 'public'::regnamespace AND c.relkind = 'r';

CREATE OR REPLACE FUNCTION mysql.show_table_status(pattern text)
RETURNS TABLE ("Name" text, "Engine" text, "Rows" bigint, "Data_length" bigint, "Index_length" bigint, "Collation" text) LANGUAGE sql STABLE AS $$
  SELECT "TABLE_NAME", "ENGINE", "TABLE_ROWS", "DATA_LENGTH", "INDEX_LENGTH", "TABLE_COLLATION" FROM mysql."TABLES" WHERE "TABLE_NAME" LIKE pattern ORDER BY "TABLE_NAME" COLLATE "C" $$;

CREATE OR REPLACE FUNCTION mysql.show_create_table(name text) RETURNS TABLE ("Table" text, "Create Table" text) LANGUAGE sql STABLE AS $$
  SELECT name, 'CREATE TABLE `' || name || E'` (\n' || (
    SELECT string_agg(line, E',\n' ORDER BY part, n) FROM (
      SELECT 1 AS part, c.n, '  `' || "Field" || '` ' || "Type" || coalesce(' COLLATE ' || "Collation", '') || CASE WHEN "Null" = 'NO' THEN ' NOT NULL' ELSE '' END
        || CASE WHEN "Extra" = 'auto_increment' THEN ' AUTO_INCREMENT' WHEN "Default" = 'CURRENT_TIMESTAMP' THEN ' DEFAULT CURRENT_TIMESTAMP' WHEN "Default" IS NOT NULL THEN ' DEFAULT ''' || "Default" || '''' WHEN "Null" = 'YES' AND "Type" !~ 'text|blob|json' THEN ' DEFAULT NULL' ELSE '' END
        || CASE WHEN "Extra" LIKE '%on update%' THEN ' ON UPDATE CURRENT_TIMESTAMP' ELSE '' END AS line
      FROM mysql.show_columns(name) WITH ORDINALITY AS c ("Field", "Type", "Collation", "Null", "Key", "Default", "Extra", "Privileges", "Comment", n)
      UNION ALL
      SELECT 2, min(i.n), '  ' || CASE WHEN "Key_name" = 'PRIMARY' THEN 'PRIMARY KEY' ELSE CASE WHEN min("Non_unique") = 0 THEN 'UNIQUE ' ELSE '' END || 'KEY `' || "Key_name" || '`' END
        || ' (' || string_agg('`' || "Column_name" || '`' || coalesce('(' || "Sub_part" || ')', ''), ',' ORDER BY "Seq_in_index") || ')'
      FROM mysql.show_index(name) WITH ORDINALITY AS i ("Table", "Non_unique", "Key_name", "Seq_in_index", "Column_name", "Sub_part", "Index_type", n) GROUP BY "Key_name"
      UNION ALL
      SELECT 3, oid::bigint, '  CONSTRAINT `' || conname || '` ' || replace(pg_get_constraintdef(oid), '"', '`') FROM pg_constraint WHERE conrelid = mysql.table_id(name) AND contype = 'f'
    ) lines) || E'\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci' $$;

-- Locks by name, which last until the connection closes
CREATE OR REPLACE FUNCTION mysql.get_lock(text, numeric) RETURNS int LANGUAGE plpgsql AS $$
DECLARE until timestamptz := clock_timestamp() + make_interval(secs => greatest($2, 0)::double precision);
BEGIN
  LOOP
    IF pg_try_advisory_lock(hashtextextended($1, 0)) THEN RETURN 1; END IF;
    IF clock_timestamp() >= until THEN RETURN 0; END IF;
    PERFORM pg_sleep(0.05);
  END LOOP;
END $$;
CREATE OR REPLACE FUNCTION mysql.release_lock(text) RETURNS int LANGUAGE sql VOLATILE AS $$ SELECT pg_advisory_unlock(hashtextextended($1, 0))::int $$;
CREATE OR REPLACE FUNCTION mysql.inet_ntoa(numeric) RETURNS text LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $$ SELECT host('0.0.0.0'::inet + $1::bigint) $$;
CREATE OR REPLACE FUNCTION mysql.inet_aton(text) RETURNS bigint LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE AS $$ SELECT $1::inet - '0.0.0.0'::inet $$;
