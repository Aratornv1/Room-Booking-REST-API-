-- A user can have at most 3 future active bookings. The application checks this before the
-- insert. The trigger keeps the rule for every other writer too.
-- The count is only safe in READ COMMITTED, where it sees what was committed while it waited.
CREATE FUNCTION enforce_booking_limit() RETURNS trigger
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
        WHERE user_id = NEW.user_id AND status = 'active'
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
    BEFORE INSERT OR UPDATE OF user_id, status, starts_at ON bookings
    FOR EACH ROW
    WHEN (NEW.status = 'active')
    EXECUTE FUNCTION enforce_booking_limit();
