-- Development data only. All users have the password "roombook-dev-password".
-- Safe to run more than once. All times are in UTC. Load it with "php artisan db:seed".

INSERT INTO users (name, email, password_hash, role) VALUES
    ('Admin', 'admin@example.com', '$2y$12$bLgYGMjvl.HuNg1aNtSK4eT1KnTaq8fWgxAZcYf9QKNUFGMUTm4PW', 'admin'),
    ('Alice', 'alice@example.com', '$2y$12$bLgYGMjvl.HuNg1aNtSK4eT1KnTaq8fWgxAZcYf9QKNUFGMUTm4PW', 'user'),
    ('Bob',   'bob@example.com',   '$2y$12$bLgYGMjvl.HuNg1aNtSK4eT1KnTaq8fWgxAZcYf9QKNUFGMUTm4PW', 'user')
ON CONFLICT (email) DO NOTHING;

INSERT INTO rooms (name, capacity, is_active) VALUES
    ('Blue',   8,  TRUE),
    ('Green',  4,  TRUE),
    ('Red',    20, TRUE),
    ('Yellow', 6,  FALSE)
ON CONFLICT (name) DO NOTHING;

-- Bookings are placed relative to the current day and are added only to an empty table.
WITH today AS (
    SELECT date_trunc('day', now(), 'UTC') AS midnight
),
sample (room_name, email, title, start_offset, duration, is_cancelled) AS (
    VALUES
        ('Blue',  'alice@example.com', 'Retrospective',   INTERVAL '-1 day 10 hours', INTERVAL '1 hour',     FALSE),
        ('Blue',  'bob@example.com',   'Daily meeting',   INTERVAL '9 hours',         INTERVAL '15 minutes', FALSE),
        ('Blue',  'alice@example.com', 'Sprint planning', INTERVAL '1 day 10 hours',  INTERVAL '1 hour',     FALSE),
        ('Blue',  'bob@example.com',   'Design review',   INTERVAL '1 day 11 hours',  INTERVAL '90 minutes', FALSE),
        ('Green', 'alice@example.com', 'Interview',       INTERVAL '2 days 14 hours', INTERVAL '45 minutes', FALSE),
        ('Red',   'bob@example.com',   'Workshop',        INTERVAL '3 days 9 hours',  INTERVAL '4 hours',    TRUE)
)
INSERT INTO bookings (room_id, user_id, title, starts_at, ends_at, completed_at, cancelled_at, cancelled_by)
SELECT r.id,
       u.id,
       s.title,
       t.midnight + s.start_offset,
       t.midnight + s.start_offset + s.duration,
       CASE
           WHEN NOT s.is_cancelled AND t.midnight + s.start_offset + s.duration <= now()
           THEN t.midnight + s.start_offset + s.duration
       END,
       CASE WHEN s.is_cancelled THEN now() END,
       CASE WHEN s.is_cancelled THEN u.id END
FROM sample s
CROSS JOIN today t
JOIN rooms r ON r.name = s.room_name
JOIN users u ON u.email = s.email
WHERE NOT EXISTS (SELECT 1 FROM bookings);

INSERT INTO booking_attendees (booking_id, email)
SELECT b.id, 'carol@example.com'
FROM bookings b
JOIN rooms r ON r.id = b.room_id
WHERE b.title = 'Sprint planning' AND r.name = 'Blue'
ON CONFLICT DO NOTHING;
