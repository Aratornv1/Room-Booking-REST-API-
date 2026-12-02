<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Written in SQL, because the schema builder has no exclusion constraints or triggers.
//
// There is no status column: the status follows from the times of the changes. A booking
// holds its time while cancelled_at, completed_at and payment_failed_at are empty. A booking
// of a paid room is pending until the payment succeeds, and has no activated_at until then.
return new class extends Migration {
    public function up(): void
    {
        // Needed to combine "=" on room_id with "&&" on a time range in one GiST index.
        DB::unprepared('CREATE EXTENSION IF NOT EXISTS btree_gist');

        DB::unprepared(<<<'SQL'
            CREATE TABLE bookings (
                id                BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                room_id           BIGINT       NOT NULL REFERENCES rooms (id) ON DELETE RESTRICT,
                user_id           BIGINT       NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
                title             VARCHAR(200) NOT NULL,
                starts_at         TIMESTAMPTZ  NOT NULL,
                ends_at           TIMESTAMPTZ  NOT NULL,
                created_at        TIMESTAMPTZ  NOT NULL DEFAULT now(),
                activated_at      TIMESTAMPTZ  DEFAULT now(),
                cancelled_at      TIMESTAMPTZ,
                cancelled_by      BIGINT       REFERENCES users (id) ON DELETE RESTRICT,
                completed_at      TIMESTAMPTZ,
                payment_failed_at TIMESTAMPTZ,
                refunded_at       TIMESTAMPTZ,
                -- The price is fixed at the time of booking.
                amount_cents      INTEGER      NOT NULL DEFAULT 0,
                -- Names the charge at the payment provider, so a repeated request cannot charge twice.
                payment_key       VARCHAR(32)  CONSTRAINT bookings_payment_key_unique UNIQUE,

                CONSTRAINT bookings_duration CHECK (
                    ends_at - starts_at BETWEEN INTERVAL '15 minutes' AND INTERVAL '4 hours'
                ),
                CONSTRAINT bookings_cancellation CHECK (
                    (cancelled_at IS NULL) = (cancelled_by IS NULL)
                ),
                CONSTRAINT bookings_amount CHECK (amount_cents >= 0),
                CONSTRAINT bookings_payment_key CHECK ((amount_cents > 0) = (payment_key IS NOT NULL)),
                -- Only a booking that waits for a payment, or lost it, was never activated.
                CONSTRAINT bookings_activation CHECK (
                    activated_at IS NOT NULL
                    OR (amount_cents > 0 AND cancelled_at IS NULL AND completed_at IS NULL)
                ),
                CONSTRAINT bookings_payment_failure CHECK (
                    payment_failed_at IS NULL OR activated_at IS NULL
                ),
                CONSTRAINT bookings_one_final_state CHECK (
                    num_nonnulls(cancelled_at, completed_at, payment_failed_at) <= 1
                ),
                CONSTRAINT bookings_refund CHECK (
                    refunded_at IS NULL OR (cancelled_at IS NOT NULL AND amount_cents > 0)
                ),
                -- Bookings that hold a time in one room must not overlap. The ranges are half-open.
                CONSTRAINT bookings_no_overlap EXCLUDE USING gist (
                    room_id WITH =,
                    tstzrange(starts_at, ends_at, '[)') WITH &&
                ) WHERE (cancelled_at IS NULL AND completed_at IS NULL AND payment_failed_at IS NULL)
            );

            CREATE INDEX bookings_user_id_starts_at_idx ON bookings (user_id, starts_at);
            CREATE INDEX bookings_starts_at_idx ON bookings (starts_at);
            CREATE INDEX bookings_active_ends_at_idx ON bookings (ends_at)
                WHERE activated_at IS NOT NULL AND cancelled_at IS NULL AND completed_at IS NULL;
            -- For the reconciliation of payments.
            CREATE INDEX bookings_pending_payment_idx ON bookings (created_at)
                WHERE activated_at IS NULL AND payment_failed_at IS NULL;
            CREATE INDEX bookings_unrefunded_idx ON bookings (id)
                WHERE cancelled_at IS NOT NULL AND amount_cents > 0 AND refunded_at IS NULL;

            -- The booking owner also counts as an attendee but is not stored here.
            CREATE TABLE booking_attendees (
                booking_id BIGINT       NOT NULL REFERENCES bookings (id) ON DELETE CASCADE,
                email      VARCHAR(254) NOT NULL CHECK (email = lower(email)),
                PRIMARY KEY (booking_id, email)
            );
            SQL);

        // A user can have at most 3 future bookings that hold a time. The application checks
        // this before the insert. The trigger keeps the rule for every other writer too.
        // The count is only safe in READ COMMITTED, where it sees what was committed while
        // it waited.
        DB::unprepared(<<<'SQL'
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
            SQL);

        // Cancelling, completing or failing a booking cannot break the limit.
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER bookings_future_limit
                BEFORE INSERT OR UPDATE OF user_id, starts_at, cancelled_at, completed_at, payment_failed_at
                ON bookings
                FOR EACH ROW
                WHEN (NEW.cancelled_at IS NULL AND NEW.completed_at IS NULL AND NEW.payment_failed_at IS NULL)
                EXECUTE FUNCTION enforce_booking_limit();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE booking_attendees');
        DB::unprepared('DROP TABLE bookings');
        DB::unprepared('DROP FUNCTION enforce_booking_limit()');
    }
};
