-- A whole country that does not exist: 2 000 wards, 1 000 000 farmers, 1 000 000 weighings. Only for a load test, in a database of its own.
-- Start with: php artisan migrate && php artisan tshala:demo
\set ON_ERROR_STOP 1
SELECT set_config('load.nation', (SELECT path FROM areas WHERE level = 'nation'), false);
CREATE TEMP TABLE p AS SELECT gen_random_uuid() id, n FROM generate_series(1, 9) n;
INSERT INTO areas (id, parent_id, level, name, path, created_at, updated_at) SELECT p.id, a.id, 'province', 'Load province '||n, a.path||p.id||'/', now(), now() FROM p, areas a WHERE a.level = 'nation';
CREATE TEMP TABLE r AS SELECT gen_random_uuid() id, p.id AS up, (p.n - 1) * 8 + k AS n FROM p, generate_series(1, 8) k;
INSERT INTO areas (id, parent_id, level, name, path, created_at, updated_at) SELECT r.id, r.up, 'region', 'Load region '||n, a.path||r.id||'/', now(), now() FROM r JOIN areas a ON a.id = r.up;
CREATE TEMP TABLE w AS SELECT gen_random_uuid() id, r.id AS up, (row_number() OVER ())::int AS n FROM r, generate_series(1, 28) k LIMIT 2000;
INSERT INTO areas (id, parent_id, level, name, path, created_at, updated_at) SELECT w.id, w.up, 'ward', 'Load ward '||n, a.path||w.id||'/', now(), now() FROM w JOIN areas a ON a.id = w.up;
ALTER TABLE w ADD path varchar; UPDATE w SET path = a.path FROM areas a WHERE a.id = w.id; CREATE UNIQUE INDEX ON w (n);
-- One officer and one manager for each ward. The password is the one of the demo, the key of each phone is "load-<n>".
CREATE TEMP TABLE o AS SELECT gen_random_uuid() id, n, k AS role FROM w, unnest(ARRAY['field-officer', 'ward-manager']) k;
INSERT INTO users (id, name, email, password, is_staff, language, created_at, updated_at) SELECT o.id, 'Load '||role||' '||n, role||'-'||n||'@load.example', (SELECT password FROM users WHERE email = 'field-officer@example.com'), true, 'en', now(), now() FROM o;
INSERT INTO assignments (id, user_id, role, area_id, created_at, updated_at) SELECT gen_random_uuid(), o.id, o.role, w.id, now(), now() FROM o JOIN w ON w.n = o.n;
INSERT INTO devices (id, user_id, name, token_hash, app_version, signed_in_at, seen_at, created_at, updated_at) SELECT gen_random_uuid(), id, 'Load phone', encode(sha256(convert_to('load-'||n, 'UTF8')), 'hex'), '0.20.0', now(), now(), now(), now() FROM o WHERE role = 'field-officer';
-- Farmers. 20 000 of them have a page of their own.
CREATE TEMP TABLE f AS SELECT gen_random_uuid() id, n, (n % 2000) + 1 AS ward FROM generate_series(1, 1000000) n;
INSERT INTO users (id, name, phone, email, password, is_staff, language, created_at, updated_at) SELECT f.id, 'Load farmer '||n, '+2761'||lpad(n::text, 7, '0'), 'farmer-'||n||'@load.example', (SELECT password FROM users WHERE email = 'field-officer@example.com'), false, 'en', now(), now() FROM f WHERE n <= 20000;
INSERT INTO assignments (id, user_id, role, area_id, created_at, updated_at) SELECT gen_random_uuid(), f.id, 'farmer', w.id, now(), now() FROM f JOIN w ON w.n = f.ward WHERE f.n <= 20000;
INSERT INTO farmers (id, number, user_id, area_id, area_path, name, farms, answers, language, face, adults, children, born, sex, created_at, updated_at)
SELECT f.id, 'L-'||f.n, CASE WHEN f.n <= 20000 THEN f.id END, w.id, w.path, 'Load farmer '||f.n, '["vegetables", "eggs"]', '{"messages": true}', 'en', f.n % 7, 2, f.n % 4, 1950 + f.n % 57, CASE WHEN f.n % 5 < 3 THEN 'woman' ELSE 'man' END, now() - (f.n % 200) * interval '1 day', now() - (f.n % 200) * interval '1 day' FROM f JOIN w ON w.n = f.ward;
INSERT INTO weighings (number, weighed_on, farmer_id, area_id, area_path, product, name, picture, unit, crates, net, first_net, grade, graded_at, by_id, by_name, weighed_at)
SELECT 'L'||f.n, current_date - (f.n % 60), f.id, w.id, w.path, s.product, s.name, s.picture, s.unit, '[12.5]', 5 + f.n % 40, 5 + f.n % 40, (ARRAY['A','B','C'])[1 + f.n % 3], now(), o.id, 'Load', now() - (f.n % 60) * interval '1 day'
FROM f JOIN w ON w.n = f.ward JOIN o ON o.n = w.n AND o.role = 'field-officer' CROSS JOIN (SELECT product, name, picture, unit FROM weighings WHERE unit = 'kg' LIMIT 1) s;
-- The sums that the program keeps itself
INSERT INTO ward_weeks (area_id, week, score, numbers) SELECT w.id, date_trunc('week', current_date)::date - 7 * k, 40 + (w.n + k) % 60, jsonb_set(jsonb_set(s.numbers, '{farmers}', '500'), '{visited}', to_jsonb((w.n * 7 + k) % 500)) FROM w, generate_series(0, 25) k, (SELECT numbers FROM ward_weeks ORDER BY week DESC LIMIT 1) s;
INSERT INTO ward_state (area_id, area_path, state, score, numbers, counted_at) SELECT w.id, w.path, s.state, 40 + w.n % 60, s.numbers, now() FROM w, (SELECT state, numbers FROM ward_state LIMIT 1) s;
INSERT INTO ward_weights (area_id, day, area_path, product, name, picture, unit, good, refused, waiting, slips) SELECT w.id, current_date - k, w.path, s.product, s.name, s.picture, s.unit, 100 + w.n % 300, 5, 0, 8 FROM w, generate_series(0, 59) k, (SELECT product, name, picture, unit FROM ward_weights WHERE unit = 'kg' LIMIT 1) s;
INSERT INTO ward_month_weights (area_id, month, area_path, product, amount) SELECT area_id, date_trunc('month', day)::date, area_path, product, sum(good) FROM ward_weights WHERE area_id IN (SELECT id FROM w) GROUP BY 1, 2, 3, 4;
INSERT INTO ward_harvest (area_id, crop_id, week, area_path, kg, farmers) SELECT w.id, c.id, date_trunc('week', current_date)::date - 7 * k, w.path, 200 + w.n % 400, 40 FROM w, generate_series(0, 25) k, (SELECT id FROM crops LIMIT 3) c;
VACUUM ANALYZE;
