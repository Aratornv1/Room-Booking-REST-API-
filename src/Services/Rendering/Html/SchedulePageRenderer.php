<?php

declare(strict_types=1);

namespace Roombook\Services\Rendering\Html;

use DateTimeImmutable;
use DateTimeZone;
use Roombook\Domain\User\User;
use Roombook\Services\Schedule\DailySchedule;
use Roombook\Services\Schedule\ScheduleEntry;
use Roombook\Services\Schedule\ScheduleVisibility;

/**
 * Builds the schedule HTML. Every value that is not fixed text is escaped.
 */
final readonly class SchedulePageRenderer
{
    public function __construct(private ScheduleVisibility $visibility)
    {
    }

    public function render(DailySchedule $schedule, User $viewer): string
    {
        $content = '<h1>Schedule for ' . HtmlDocument::escape($schedule->date) . '</h1>'
            . '<p>Times are in ' . HtmlDocument::escape($schedule->timeZone->getName()) . '.</p>';

        if ($schedule->rooms === []) {
            $content .= '<p>There are no rooms.</p>';
        }

        foreach ($schedule->rooms as $room) {
            $content .= '<h2>' . HtmlDocument::escape($room->roomName) . '</h2>';

            if ($room->entries === []) {
                $content .= '<p>No bookings today.</p>';
                continue;
            }

            $content .= '<table border="1"><thead><tr><th>From</th><th>To</th><th>Title</th>'
                . '<th>Booked by</th></tr></thead><tbody>';

            foreach ($room->entries as $entry) {
                $content .= $this->row($entry, $schedule->date, $schedule->timeZone, $viewer);
            }

            $content .= '</tbody></table>';
        }

        return HtmlDocument::wrap('Schedule', $content);
    }

    private function row(ScheduleEntry $entry, string $date, DateTimeZone $timeZone, User $viewer): string
    {
        $visible = $this->visibility->canSeeDetails($viewer, $entry);

        return '<tr><td>' . HtmlDocument::escape(self::time($entry->start, $date, $timeZone))
            . '</td><td>' . HtmlDocument::escape(self::time($entry->end, $date, $timeZone))
            . '</td><td>' . HtmlDocument::escape($visible ? $entry->title : 'Booked')
            . '</td><td>' . HtmlDocument::escape($visible ? $entry->ownerName : '') . '</td></tr>';
    }

    /**
     * A time on another day, for a booking across midnight, is shown with its date.
     */
    private static function time(DateTimeImmutable $time, string $date, DateTimeZone $timeZone): string
    {
        $local = $time->setTimezone($timeZone);

        return $local->format($local->format('Y-m-d') === $date ? 'H:i' : 'Y-m-d H:i');
    }
}
