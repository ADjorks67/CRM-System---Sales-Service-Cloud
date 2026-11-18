<?php

namespace App\Services\Slots;

use App\Enums\PrintOrderStatus;
use App\Models\Company;
use App\Models\PrintOrder;
use App\Support\OpeningHours;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class SlotAvailabilityService
{
    /**
     * Return available pickup slot start times for the next N days (Africa/Accra).
     *
     * @return Collection<int, Carbon>
     */
    public function availableSlots(Company $shop, int $days = 14): Collection
    {
        return $this->calendarDays($shop, $days)
            ->filter(fn (array $day) => $day['status'] === 'available')
            ->flatMap(fn (array $day) => collect($day['times'])->map(
                fn (array $time) => Carbon::parse($time['value'], 'Africa/Accra')
            ))
            ->values();
    }

    /**
     * Day-by-day calendar for the public order picker.
     *
     * @return Collection<int, array{date: string, label: string, weekday: string, status: string, message: string, times: list<array{value: string, label: string}>}>
     */
    public function calendarDays(Company $shop, int $days = 14): Collection
    {
        $settings = $shop->settings ?? [];
        $slotMinutes = max(15, (int) ($settings['slot_length_minutes'] ?? 30));
        $leadHours = (int) ($settings['slot_lead_time_hours'] ?? 2);
        $maxPerSlot = max(1, (int) ($settings['slot_max_orders'] ?? 3));
        $closedDates = collect($settings['closed_dates'] ?? [])->map(fn ($d) => (string) $d)->all();

        $tz = 'Africa/Accra';
        $now = now($tz)->addHours(max(0, $leadHours));
        $daysOut = collect();

        for ($day = 0; $day < $days; $day++) {
            $date = now($tz)->startOfDay()->addDays($day);
            $dateKey = $date->toDateString();
            $label = $date->format('j M');
            $weekday = $date->format('D');

            if (in_array($dateKey, $closedDates, true) || ! OpeningHours::isOpenOn($settings, $date)) {
                $daysOut->push([
                    'date' => $dateKey,
                    'label' => $label,
                    'weekday' => $weekday,
                    'status' => 'closed',
                    'message' => 'This shop is closed on this day. Choose another day, or contact the shop.',
                    'times' => [],
                ]);

                continue;
            }

            [$openHour, $closeHour] = OpeningHours::hoursForDate($settings, $date);

            $times = [];
            $hadFutureSlots = false;

            for ($hour = $openHour; $hour < $closeHour; $hour++) {
                for ($minute = 0; $minute < 60; $minute += $slotMinutes) {
                    $slot = $date->copy()->setTime($hour, $minute, 0);

                    if ($slot->lt($now)) {
                        continue;
                    }

                    $hadFutureSlots = true;
                    $count = $this->ordersInSlot($shop, $slot, $slotMinutes);

                    if ($count < $maxPerSlot) {
                        $times[] = [
                            'value' => $slot->format('Y-m-d\TH:i'),
                            'label' => $slot->format('g:i A'),
                        ];
                    }
                }
            }

            if ($times === []) {
                $daysOut->push([
                    'date' => $dateKey,
                    'label' => $label,
                    'weekday' => $weekday,
                    'status' => $hadFutureSlots ? 'full' : 'closed',
                    'message' => $hadFutureSlots
                        ? 'This day is fully booked. Choose another day, or contact the shop to arrange a time.'
                        : 'No pickup times left today. Choose another day, or contact the shop.',
                    'times' => [],
                ]);

                continue;
            }

            $daysOut->push([
                'date' => $dateKey,
                'label' => $label,
                'weekday' => $weekday,
                'status' => 'available',
                'message' => 'Pick an available time below.',
                'times' => $times,
            ]);
        }

        return $daysOut->values();
    }

    public function isAvailable(Company $shop, Carbon $when): bool
    {
        $target = $when->timezone('Africa/Accra')->seconds(0)->format('Y-m-d\TH:i');

        return $this->availableSlots($shop, 21)->contains(
            fn (Carbon $slot) => $slot->format('Y-m-d\TH:i') === $target
        );
    }

    private function ordersInSlot(Company $shop, Carbon $slot, int $slotMinutes): int
    {
        return PrintOrder::withoutGlobalScopes()
            ->where('tenant_id', $shop->id)
            ->whereBetween('requested_deadline_at', [
                $slot->copy()->utc(),
                $slot->copy()->addMinutes($slotMinutes)->utc()->subSecond(),
            ])
            ->whereNotIn('status', [
                PrintOrderStatus::Cancelled->value,
                PrintOrderStatus::Completed->value,
            ])
            ->count();
    }
}
