<?php

declare(strict_types=1);

namespace Roombook\Http\View;

use DateTimeImmutable;
use DateTimeZone;
use Roombook\Application\Schedule\RoomSchedule;
use Roombook\Application\Schedule\ScheduleEntry;
use Roombook\Domain\User\Role;
use Roombook\Domain\User\User;

/**
 * Builds the schedule HTML. Every value that is not fixed text goes through escape().
 */
final class SchedulePage
{
    /**
     * @param list<RoomSchedule> $rooms
     */
    public static function render(string $date, DateTimeZone $timeZone, array $rooms, User $viewer): string
    {
        $content = '<h1>Schedule for ' . self::escape($date) . '</h1>'
            . '<p>Times are in ' . self::escape($timeZone->getName()) . '.</p>';

        if ($rooms === []) {
            $content .= '<p>There are no rooms.</p>';
        }

        foreach ($rooms as $room) {
            $content .= '<h2>' . self::escape($room->roomName) . '</h2>';

            if ($room->entries === []) {
                $content .= '<p>No bookings today.</p>';
                continue;
            }

            $content .= '<table border="1"><thead><tr><th>From</th><th>To</th><th>Title</th>'
                . '<th>Booked by</th></tr></thead><tbody>';

            foreach ($room->entries as $entry) {
                $content .= self::row($entry, $date, $timeZone, $viewer);
            }

            $content .= '</tbody></table>';
        }

        return self::document('Schedule', $content);
    }

    public static function unauthorized(): string
    {
        return self::document('Log in required', '<h1>Log in required</h1><p>Log in to see the schedule.</p>');
    }

    /**
     * Other users see only that the time is booked.
     */
    private static function row(ScheduleEntry $entry, string $date, DateTimeZone $timeZone, User $viewer): string
    {
        $visible = $viewer->role === Role::Admin || $viewer->id === $entry->ownerId;

        return '<tr><td>' . self::escape(self::time($entry->start, $date, $timeZone))
            . '</td><td>' . self::escape(self::time($entry->end, $date, $timeZone))
            . '</td><td>' . self::escape($visible ? $entry->title : 'Booked')
            . '</td><td>' . self::escape($visible ? $entry->ownerName : '') . '</td></tr>';
    }

    /**
     * A time on another day, for a booking across midnight, is shown with its date.
     */
    private static function time(DateTimeImmutable $time, string $date, DateTimeZone $timeZone): string
    {
        $local = $time->setTimezone($timeZone);

        return $local->format($local->format('Y-m-d') === $date ? 'H:i' : 'Y-m-d H:i');
    }

    private static function document(string $title, string $content): string
    {
        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . self::escape($title) . '</title></head><body>' . $content . '</body></html>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
