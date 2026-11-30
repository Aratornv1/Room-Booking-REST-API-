-- Needed to combine "=" on room_id with "&&" on a time range in one GiST index.
CREATE EXTENSION IF NOT EXISTS btree_gist;

CREATE TABLE bookings (
    id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    room_id      BIGINT       NOT NULL REFERENCES rooms (id) ON DELETE RESTRICT,
    user_id      BIGINT       NOT NULL REFERENCES users (id) ON DELETE RESTRICT,
    title        VARCHAR(200) NOT NULL,
    starts_at    TIMESTAMPTZ  NOT NULL,
    ends_at      TIMESTAMPTZ  NOT NULL,
    status       VARCHAR(10)  NOT NULL DEFAULT 'active'
                 CHECK (status IN ('active', 'cancelled', 'completed')),
    created_at   TIMESTAMPTZ  NOT NULL DEFAULT now(),
    cancelled_at TIMESTAMPTZ,
    cancelled_by BIGINT       REFERENCES users (id) ON DELETE RESTRICT,

    CONSTRAINT bookings_duration CHECK (
        ends_at - starts_at BETWEEN INTERVAL '15 minutes' AND INTERVAL '4 hours'
    ),
    CONSTRAINT bookings_cancellation CHECK (
        (status = 'cancelled') = (cancelled_at IS NOT NULL)
        AND (status = 'cancelled') = (cancelled_by IS NOT NULL)
    ),
    -- Active bookings of one room must not overlap. The ranges are half-open.
    CONSTRAINT bookings_no_overlap EXCLUDE USING gist (
        room_id WITH =,
        tstzrange(starts_at, ends_at, '[)') WITH &&
    ) WHERE (status = 'active')
);

CREATE INDEX bookings_user_id_starts_at_idx ON bookings (user_id, starts_at);
CREATE INDEX bookings_starts_at_idx ON bookings (starts_at);
CREATE INDEX bookings_active_ends_at_idx ON bookings (ends_at) WHERE status = 'active';

-- The booking owner also counts as an attendee but is not stored here.
CREATE TABLE booking_attendees (
    booking_id BIGINT       NOT NULL REFERENCES bookings (id) ON DELETE CASCADE,
    email      VARCHAR(254) NOT NULL CHECK (email = lower(email)),
    PRIMARY KEY (booking_id, email)
);
