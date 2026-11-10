<?php

namespace App\Services\Slots;

use App\Enums\PrintOrderStatus;
use App\Models\Company;
use App\Models\PrintOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class SlotAvailabilityService
{
    /**
     * Return available pickup slot start times for the next N days (Africa/Accra).
     *
     * @return Collection<int, Carbon>
     */
    public function availableSlots(Company $shop, int $days = 7): Collection
    {
        $settings = $shop->settings ?? [];
        $slotMinutes = (int) ($settings['slot_length_minutes'] ?? 30);
        $leadHours = (int) ($settings['slot_lead_time_hours'] ?? 2);
        $maxPerSlot = (int) ($settings['slot_max_orders'] ?? 3);
        $closedDates = collect($settings['closed_dates'] ?? [])->map(fn ($d) => (string) $d)->all();
        $openHour = (int) ($settings['open_hour'] ?? 8);
        $closeHour = (int) ($settings['close_hour'] ?? 17);

        $tz = 'Africa/Accra';
        $now = now($tz)->addHours(max(0, $leadHours));
        $slots = collect();

        for ($day = 0; $day < $days; $day++) {
            $date = now($tz)->startOfDay()->addDays($day);
            $dateKey = $date->toDateString();

            if (in_array($dateKey, $closedDates, true)) {
                continue;
            }

            // Default: Mon–Sat open; Sunday closed unless overridden.
            if ($date->isSunday() && empty($settings['open_sundays'])) {
                continue;
            }

            for ($hour = $openHour; $hour < $closeHour; $hour++) {
                for ($minute = 0; $minute < 60; $minute += max(15, $slotMinutes)) {
                    $slot = $date->copy()->setTime($hour, $minute, 0);

                    if ($slot->lt($now)) {
                        continue;
                    }

                    $count = PrintOrder::withoutGlobalScopes()
                        ->where('tenant_id', $shop->id)
                        ->whereBetween('requested_deadline_at', [
                            $slot->copy()->utc(),
                            $slot->copy()->addMinutes($slotMinutes)->utc(),
                        ])
                        ->whereNotIn('status', [
                            PrintOrderStatus::Cancelled->value,
                            PrintOrderStatus::Completed->value,
                        ])
                        ->count();

                    if ($count < $maxPerSlot) {
                        $slots->push($slot->copy());
                    }
                }
            }
        }

        return $slots->take(48)->values();
    }

    public function isAvailable(Company $shop, Carbon $when): bool
    {
        return $this->availableSlots($shop, 14)->contains(
            fn (Carbon $slot) => $slot->equalTo($when->timezone('Africa/Accra')->seconds(0))
        );
    }
}
