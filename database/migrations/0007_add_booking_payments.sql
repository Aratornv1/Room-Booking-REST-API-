-- Paid rooms. A booking of a paid room is pending until the payment succeeds: it holds the
-- time, but activated_at is empty. A declined payment sets payment_failed_at and frees the time.
-- A booking holds its time while cancelled_at, completed_at and payment_failed_at are empty.

-- Prices and amounts are in the smallest unit of one currency. 0 means free.
ALTER TABLE rooms
    ADD COLUMN price_per_hour_cents INTEGER NOT NULL DEFAULT 0
        CONSTRAINT rooms_price CHECK (price_per_hour_cents BETWEEN 0 AND 10000000);

-- The trigger, two constraints and one index use the old condition.
DROP TRIGGER bookings_future_limit ON bookings;

ALTER TABLE bookings
    DROP CONSTRAINT bookings_one_final_state,
    DROP CONSTRAINT bookings_no_overlap;

DROP INDEX bookings_active_ends_at_idx;

ALTER TABLE bookings
    -- The price is fixed at the time of booking.
    ADD COLUMN amount_cents INTEGER NOT NULL DEFAULT 0,
    -- Names the charge at the payment provider, so a repeated request cannot charge twice.
    ADD COLUMN payment_key VARCHAR(32) CONSTRAINT bookings_payment_key_unique UNIQUE,
    ADD COLUMN payment_failed_at TIMESTAMPTZ,
    ADD COLUMN refunded_at TIMESTAMPTZ,
    ALTER COLUMN activated_at DROP NOT NULL;

ALTER TABLE bookings
    ADD CONSTRAINT bookings_amount CHECK (amount_cents >= 0),
    ADD CONSTRAINT bookings_payment_key CHECK ((amount_cents > 0) = (payment_key IS NOT NULL)),
    -- Only a booking that waits for a payment, or lost it, was never activated.
    ADD CONSTRAINT bookings_activation CHECK (
        activated_at IS NOT NULL
        OR (amount_cents > 0 AND cancelled_at IS NULL AND completed_at IS NULL)
    ),
    ADD CONSTRAINT bookings_payment_failure CHECK (
        payment_failed_at IS NULL OR activated_at IS NULL
    ),
    ADD CONSTRAINT bookings_one_final_state CHECK (
        num_nonnulls(cancelled_at, completed_at, payment_failed_at) <= 1
    ),
    ADD CONSTRAINT bookings_refund CHECK (
        refunded_at IS NULL OR (cancelled_at IS NOT NULL AND amount_cents > 0)
    ),
    -- Bookings that hold a time in one room must not overlap. The ranges are half-open.
    ADD CONSTRAINT bookings_no_overlap EXCLUDE USING gist (
        room_id WITH =,
        tstzrange(starts_at, ends_at, '[)') WITH &&
    ) WHERE (cancelled_at IS NULL AND completed_at IS NULL AND payment_failed_at IS NULL);

CREATE INDEX bookings_active_ends_at_idx ON bookings (ends_at)
    WHERE activated_at IS NOT NULL AND cancelled_at IS NULL AND completed_at IS NULL;

-- For bin/reconcile-payments.
CREATE INDEX bookings_pending_payment_idx ON bookings (created_at)
    WHERE activated_at IS NULL AND payment_failed_at IS NULL;

CREATE INDEX bookings_unrefunded_idx ON bookings (id)
    WHERE cancelled_at IS NOT NULL AND amount_cents > 0 AND refunded_at IS NULL;

-- A pending booking counts towards the limit, because it holds a time.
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
          AND payment_failed_at IS NULL AND starts_at > clock_timestamp() AND id <> NEW.id
    ) >= 3 THEN
        -- The application recognizes the error by the name at the start of the message.
        RAISE EXCEPTION 'bookings_future_limit: a user can have at most 3 future active bookings'
            USING ERRCODE = 'check_violation', CONSTRAINT = 'bookings_future_limit';
    END IF;

    RETURN NEW;
END;
$$;

CREATE TRIGGER bookings_future_limit
    BEFORE INSERT OR UPDATE OF user_id, starts_at, cancelled_at, completed_at, payment_failed_at
    ON bookings
    FOR EACH ROW
    WHEN (NEW.cancelled_at IS NULL AND NEW.completed_at IS NULL AND NEW.payment_failed_at IS NULL)
    EXECUTE FUNCTION enforce_booking_limit();
