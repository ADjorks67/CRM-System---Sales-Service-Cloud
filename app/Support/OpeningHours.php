<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

final class OpeningHours
{
    /**
     * @return list<string>
     */
    public static function days(): array
    {
        return [
            'monday',
            'tuesday',
            'wednesday',
            'thursday',
            'friday',
            'saturday',
            'sunday',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function dayLabels(): array
    {
        return [
            'monday' => 'Monday',
            'tuesday' => 'Tuesday',
            'wednesday' => 'Wednesday',
            'thursday' => 'Thursday',
            'friday' => 'Friday',
            'saturday' => 'Saturday',
            'sunday' => 'Sunday',
        ];
    }

    /**
     * Resolve schedule for the settings form, converting legacy free text when needed.
     *
     * @param  array<string, mixed>  $settings
     * @return array{schedule: array<string, array{open: bool, opens_at: ?string, closes_at: ?string}>, notes: string}
     */
    public static function forForm(array $settings): array
    {
        $schedule = self::normalizeSchedule($settings['opening_hours_schedule'] ?? null);
        $notes = trim((string) ($settings['opening_hours_notes'] ?? ''));

        if ($schedule === null) {
            $legacy = trim((string) ($settings['opening_hours'] ?? ''));
            $schedule = self::defaultSchedule();
            if ($legacy !== '' && $notes === '') {
                $notes = $legacy;
            }
        }

        return [
            'schedule' => $schedule,
            'notes' => $notes,
        ];
    }

    /**
     * Validate and normalize posted weekly hours.
     *
     * @param  array<string, mixed>  $input
     * @return array{schedule: array<string, array{open: bool, opens_at: ?string, closes_at: ?string}>, notes: ?string, summary: string}
     */
    public static function fromRequest(array $input): array
    {
        $posted = is_array($input['opening_hours_schedule'] ?? null)
            ? $input['opening_hours_schedule']
            : [];
        $notes = trim((string) ($input['opening_hours_notes'] ?? ''));
        $schedule = [];
        $errors = [];

        foreach (self::days() as $day) {
            $row = is_array($posted[$day] ?? null) ? $posted[$day] : [];
            $open = filter_var($row['open'] ?? false, FILTER_VALIDATE_BOOLEAN)
                || (string) ($row['open'] ?? '') === '1';
            $opensAt = self::normalizeTime($row['opens_at'] ?? null);
            $closesAt = self::normalizeTime($row['closes_at'] ?? null);

            if (! $open) {
                $schedule[$day] = [
                    'open' => false,
                    'opens_at' => null,
                    'closes_at' => null,
                ];

                continue;
            }

            if ($opensAt === null || $closesAt === null) {
                $errors["opening_hours_schedule.{$day}.opens_at"] = self::dayLabels()[$day].' needs both opening and closing times when marked Open.';
                $schedule[$day] = [
                    'open' => true,
                    'opens_at' => $opensAt,
                    'closes_at' => $closesAt,
                ];

                continue;
            }

            if ($opensAt >= $closesAt) {
                $errors["opening_hours_schedule.{$day}.closes_at"] = self::dayLabels()[$day].': opening time must be earlier than closing time.';
            }

            $schedule[$day] = [
                'open' => true,
                'opens_at' => $opensAt,
                'closes_at' => $closesAt,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'schedule' => $schedule,
            'notes' => $notes !== '' ? $notes : null,
            'summary' => self::summary($schedule, $notes !== '' ? $notes : null),
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    public static function isConfigured(array $settings): bool
    {
        if (filled($settings['opening_hours_schedule'] ?? null)) {
            return true;
        }

        return filled($settings['opening_hours'] ?? null) || filled($settings['opening_hours_notes'] ?? null);
    }

    /**
     * Whether the shop is open on a calendar day, using schedule when present.
     *
     * @param  array<string, mixed>  $settings
     */
    public static function isOpenOn(array $settings, Carbon $date): bool
    {
        $schedule = self::normalizeSchedule($settings['opening_hours_schedule'] ?? null);
        if ($schedule === null) {
            if ($date->isSunday() && empty($settings['open_sundays'])) {
                return false;
            }

            return true;
        }

        $key = strtolower($date->format('l'));

        return (bool) ($schedule[$key]['open'] ?? false);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array{0: int, 1: int} openHour, closeHour for a given day
     */
    public static function hoursForDate(array $settings, Carbon $date): array
    {
        $schedule = self::normalizeSchedule($settings['opening_hours_schedule'] ?? null);
        $key = strtolower($date->format('l'));

        if ($schedule !== null && ($schedule[$key]['open'] ?? false)) {
            $open = self::hourFromTime((string) $schedule[$key]['opens_at']);
            $close = self::hourFromTime((string) $schedule[$key]['closes_at'], ceil: true);

            return [$open, max($open + 1, $close)];
        }

        return [
            (int) ($settings['open_hour'] ?? 8),
            (int) ($settings['close_hour'] ?? 17),
        ];
    }

    /**
     * @return array<string, array{open: bool, opens_at: ?string, closes_at: ?string}>
     */
    public static function defaultSchedule(): array
    {
        $schedule = [];
        foreach (self::days() as $day) {
            $isSunday = $day === 'sunday';
            $schedule[$day] = [
                'open' => ! $isSunday,
                'opens_at' => $isSunday ? null : '08:00',
                'closes_at' => $isSunday ? null : '18:00',
            ];
        }

        return $schedule;
    }

    /**
     * @return array<string, array{open: bool, opens_at: ?string, closes_at: ?string}>|null
     */
    private static function normalizeSchedule(mixed $raw): ?array
    {
        if (! is_array($raw) || $raw === []) {
            return null;
        }

        $schedule = [];
        foreach (self::days() as $day) {
            $row = is_array($raw[$day] ?? null) ? $raw[$day] : [];
            $open = (bool) ($row['open'] ?? false);
            $opensAt = self::normalizeTime($row['opens_at'] ?? null);
            $closesAt = self::normalizeTime($row['closes_at'] ?? null);
            $schedule[$day] = [
                'open' => $open,
                'opens_at' => $open ? $opensAt : null,
                'closes_at' => $open ? $closesAt : null,
            ];
        }

        return $schedule;
    }

    private static function normalizeTime(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $value = trim($value);
        if (preg_match('/^\d{2}:\d{2}$/', $value) !== 1) {
            try {
                $value = Carbon::parse($value)->format('H:i');
            } catch (\Throwable) {
                return null;
            }
        }

        [$h, $m] = array_map('intval', explode(':', $value));
        if ($h < 0 || $h > 23 || $m < 0 || $m > 59) {
            return null;
        }

        return sprintf('%02d:%02d', $h, $m);
    }

    private static function hourFromTime(string $time, bool $ceil = false): int
    {
        [$h, $m] = array_map('intval', explode(':', $time));
        if ($ceil && $m > 0) {
            return min(23, $h + 1);
        }

        return $h;
    }

    /**
     * @param  array<string, array{open: bool, opens_at: ?string, closes_at: ?string}>  $schedule
     */
    private static function summary(array $schedule, ?string $notes): string
    {
        $parts = [];
        foreach (self::days() as $day) {
            $row = $schedule[$day];
            $label = substr(self::dayLabels()[$day], 0, 3);
            if (! $row['open']) {
                $parts[] = "{$label} closed";

                continue;
            }
            $parts[] = "{$label} {$row['opens_at']}-{$row['closes_at']}";
        }

        $summary = implode('; ', $parts);
        if ($notes) {
            $summary .= ' — '.$notes;
        }

        return $summary;
    }
}
