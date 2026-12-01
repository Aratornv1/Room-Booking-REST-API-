-- The status column is replaced by the times of the changes. activated_at is the time when
-- a booking became active, which can differ from the time of its creation. A booking is
-- active while cancelled_at and completed_at are both empty.

-- The trigger, two constraints and one index depend on the status column.
DROP TRIGGER bookings_future_limit ON bookings;

ALTER TABLE bookings
    DROP CONSTRAINT bookings_cancellation,
    DROP CONSTRAINT bookings_no_overlap;

DROP INDEX bookings_active_ends_at_idx;

ALTER TABLE bookings
    ADD COLUMN activated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    ADD COLUMN completed_at TIMESTAMPTZ;

-- Until now, a booking was active from its creation.
UPDATE bookings SET activated_at = created_at;

-- The real time of an earlier completion is not known. The end of the meeting is the closest.
UPDATE bookings SET completed_at = ends_at WHERE status = 'completed';

ALTER TABLE bookings DROP COLUMN status;

ALTER TABLE bookings
    ADD CONSTRAINT bookings_cancellation CHECK (
        (cancelled_at IS NULL) = (cancelled_by IS NULL)
    ),
    ADD CONSTRAINT bookings_one_final_state CHECK (
        cancelled_at IS NULL OR completed_at IS NULL
    ),
    -- Active bookings of one room must not overlap. The ranges are half-open.
    ADD CONSTRAINT bookings_no_overlap EXCLUDE USING gist (
        room_id WITH =,
        tstzrange(starts_at, ends_at, '[)') WITH &&
    ) WHERE (cancelled_at IS NULL AND completed_at IS NULL);

CREATE INDEX bookings_active_ends_at_idx ON bookings (ends_at)
    WHERE cancelled_at IS NULL AND completed_at IS NULL;

-- The same function as before, with the new condition for an active booking.
CREATE OR REPLACE FUNCTION enforce_booking_limit() RETURNS trigger
    LANGUAGE plpgsql
AS $$
BEGIN
    IF NEW.starts_at <= clock_timestamp() THEN
        RETURN NEW;
    END IF;

    -- The same lock as in the application, so writers of one user wait for each other.
    PERFORM 1 FROM users WHERE id = NEW.user_id FOR NO KEY UPDATE;

    IF (
        SELECT COUNT(*) FROM bookings
        WHERE user_id = NEW.user_id AND cancelled_at IS NULL AND completed_at IS NULL
          AND starts_at > clock_timestamp() AND id <> NEW.id
    ) >= 3 THEN
        -- The application recognizes the error by the name at the start of the message.
        RAISE EXCEPTION 'bookings_future_limit: a user can have at most 3 future active bookings'
            USING ERRCODE = 'check_violation', CONSTRAINT = 'bookings_future_limit';
    END IF;

    RETURN NEW;
END;
$$;

-- Cancelling and completing a booking cannot break the limit, so they skip the trigger.
CREATE TRIGGER bookings_future_limit
    BEFORE INSERT OR UPDATE OF user_id, starts_at, cancelled_at, completed_at ON bookings
    FOR EACH ROW
    WHEN (NEW.cancelled_at IS NULL AND NEW.completed_at IS NULL)
    EXECUTE FUNCTION enforce_booking_limit();
