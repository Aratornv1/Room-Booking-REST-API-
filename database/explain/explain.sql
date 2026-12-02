-- Query plans of the main queries on generated data.
-- It DELETES all data. Run it only on the test database, after the migrations:
--   psql -h 127.0.0.1 -U roombook -d roombook_test -v ON_ERROR_STOP=1 -f database/explain/explain.sql

\set QUIET on
\pset pager off

TRUNCATE booking_attendees, bookings, rooms, users, login_throttles RESTART IDENTITY CASCADE;

INSERT INTO users (name, email, password_hash)
SELECT 'User ' || n, 'user' || n || '@example.com', 'x' FROM generate_series(1, 2000) n;

INSERT INTO rooms (name, capacity)
SELECT 'Room ' || n, 2 + n % 20 FROM generate_series(1, 50) n;

-- The generated data gives some users more future bookings than the limit allows.
ALTER TABLE bookings DISABLE TRIGGER bookings_future_limit;

-- For every room, 8 one-hour bookings a day for 250 days, mostly in the past.
INSERT INTO bookings (room_id, user_id, title, starts_at, ends_at, completed_at)
SELECT r, 1 + (r * 7919 + d * 31 + h) % 2000, 'Meeting', s, s + INTERVAL '1 hour',
       CASE WHEN s + INTERVAL '1 hour' <= now() THEN s + INTERVAL '1 hour' END
FROM generate_series(1, 50) r
CROSS JOIN generate_series(-230, 19) d
CROSS JOIN generate_series(8, 15) h
CROSS JOIN LATERAL (SELECT date_trunc('day', now(), 'UTC') + make_interval(days => d, hours => h) AS s) t;

ALTER TABLE bookings ENABLE TRIGGER bookings_future_limit;

INSERT INTO booking_attendees (booking_id, email)
SELECT id, 'guest' || n || '@example.com' FROM bookings CROSS JOIN generate_series(1, 2) n;

ANALYZE users, rooms, bookings, booking_attendees;

\echo '## Availability of a room for a day'
EXPLAIN (ANALYZE, BUFFERS)
SELECT starts_at, ends_at FROM bookings
-- The application's parameter has the type of the column, bigint.
WHERE room_id = 7::bigint AND cancelled_at IS NULL AND completed_at IS NULL AND payment_failed_at IS NULL
  AND tstzrange(starts_at, ends_at, '[)')
      && tstzrange(date_trunc('day', now(), 'UTC') + INTERVAL '1 day',
                   date_trunc('day', now(), 'UTC') + INTERVAL '2 days', '[)')
ORDER BY starts_at;

\echo '## Future booking count of a user'
EXPLAIN (ANALYZE, BUFFERS)
SELECT COUNT(*) FROM bookings
WHERE user_id = 42 AND cancelled_at IS NULL AND completed_at IS NULL AND payment_failed_at IS NULL
  AND starts_at > now();

\echo '## One page of the bookings of a user, with rooms and attendees'
EXPLAIN (ANALYZE, BUFFERS)
WITH page AS (
    SELECT * FROM bookings WHERE user_id = 42 ORDER BY starts_at DESC, id LIMIT 20 OFFSET 0
)
SELECT b.id, r.name, a.email
FROM page b
JOIN rooms r ON r.id = b.room_id
LEFT JOIN booking_attendees a ON a.booking_id = b.id
ORDER BY b.starts_at DESC, b.id, a.email;

\echo '## One page of all bookings for an admin'
EXPLAIN (ANALYZE, BUFFERS)
WITH page AS (
    SELECT * FROM bookings ORDER BY starts_at DESC, id LIMIT 20 OFFSET 0
)
SELECT b.id, r.name, a.email
FROM page b
JOIN rooms r ON r.id = b.room_id
LEFT JOIN booking_attendees a ON a.booking_id = b.id
ORDER BY b.starts_at DESC, b.id, a.email;

\echo '## Room statistics for 30 days'
EXPLAIN (ANALYZE, BUFFERS)
WITH period AS (
    SELECT now() - INTERVAL '30 days' AS period_start, now() AS period_end
)
SELECT r.id, r.name, COUNT(b.id),
       COALESCE(SUM(EXTRACT(EPOCH FROM
           LEAST(b.ends_at, p.period_end) - GREATEST(b.starts_at, p.period_start)
       )) FILTER (WHERE b.id IS NOT NULL), 0)
FROM rooms r
CROSS JOIN period p
LEFT JOIN bookings b
       ON b.room_id = r.id AND b.activated_at IS NOT NULL AND b.cancelled_at IS NULL
      AND b.starts_at > p.period_start - INTERVAL '4 hours'
      AND b.starts_at < p.period_end AND b.ends_at > p.period_start
GROUP BY r.id, r.name
ORDER BY r.name, r.id;

\echo '## Schedule of today'
EXPLAIN (ANALYZE, BUFFERS)
SELECT r.id, r.name, b.starts_at, b.ends_at, b.title, b.user_id, u.name
FROM rooms r
LEFT JOIN bookings b
       ON b.room_id = r.id AND b.activated_at IS NOT NULL AND b.cancelled_at IS NULL
      AND b.starts_at > date_trunc('day', now(), 'UTC') - INTERVAL '4 hours'
      AND b.starts_at < date_trunc('day', now(), 'UTC') + INTERVAL '1 day'
      AND b.ends_at > date_trunc('day', now(), 'UTC')
LEFT JOIN users u ON u.id = b.user_id
WHERE r.is_active OR b.id IS NOT NULL
ORDER BY r.name, r.id, b.starts_at;

\echo '## Completion of finished bookings (rolled back)'
BEGIN;
EXPLAIN (ANALYZE, BUFFERS)
UPDATE bookings SET completed_at = now()
WHERE activated_at IS NOT NULL AND cancelled_at IS NULL AND completed_at IS NULL AND ends_at <= now();
ROLLBACK;
