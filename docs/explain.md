# Query Plans

The main queries were checked with `EXPLAIN (ANALYZE, BUFFERS)` on generated data: 100,000 bookings, 200,000 attendees, 2,000 users and 50 rooms. To repeat the check, apply the migrations to the **test** database and run the script. It deletes all data in that database.

```bash
psql -h 127.0.0.1 -U roombook -d roombook_test -v ON_ERROR_STOP=1 -f database/explain/explain.sql
```

The times below are from one run on a development machine with PostgreSQL 18 and warm caches. They show the order of magnitude, not a benchmark.

| Query | Main access to `bookings` | Time |
|---|---|---|
| Availability of a room for a day | `bookings_no_overlap` (GiST), by room and time range | 0.04 ms |
| Future booking count of a user | `bookings_user_id_starts_at_idx` | 0.03 ms |
| A user's page of bookings with attendees | `bookings_user_id_starts_at_idx`, then `booking_attendees_pkey` | 0.13 ms |
| An admin's page of all bookings | `bookings_starts_at_idx`, backward | 0.08 ms |
| Room statistics for 30 days | `bookings_starts_at_idx` | 7.4 ms |
| Schedule of today | `bookings_starts_at_idx` | 0.74 ms |
| Completion of finished bookings | `bookings_active_ends_at_idx` | 0.04 ms (no rows to change) |

PostgreSQL reads the small `rooms` table with a sequential scan, which is correct for 50 rows. The schedule also reads all users to join owner names, which is cheap at this size.

## Problem found: reports read the whole history

The schedule and statistics queries first looked for overlapping bookings with only these conditions:

```sql
starts_at < :period_end AND ends_at > :period_start
```

An index on `starts_at` can use only the upper bound, so every booking before the end of the period was read. For today's schedule, the index scan removed 92,000 rows to return 400.

A booking lasts at most 4 hours, and the `bookings_duration` constraint guarantees this. So a booking that overlaps the period cannot start more than 4 hours before it. The queries now add a lower bound:

```sql
starts_at > :period_start - INTERVAL '4 hours'
```

| Query | Before | After |
|---|---|---|
| Schedule of today | 22.9 ms | 0.74 ms |
| Room statistics for 30 days | 20.5 ms, sequential scan | 7.4 ms, index scan |

If the longest allowed booking changes, `TimeSlot::MAX_MINUTES` and the database constraint must change together.

## Parameter types matter

In the availability query, `room_id = 7` typed by hand gives an `integer` value, while the column is `bigint`. The GiST index then filtered only by time, and the room was checked afterwards. With a `bigint` value, as the application's parameter gets from the column, the index uses both conditions. The script therefore writes `7::bigint`.
