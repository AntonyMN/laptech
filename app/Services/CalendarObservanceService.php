<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;

class CalendarObservanceService
{
    /**
     * Resolve Kenya national holidays, global holidays, and relevant retail/awareness days
     * for a given date (defaulting to today in Africa/Nairobi) plus imminent upcoming days.
     */
    public function forDate(?CarbonInterface $date = null, int $lookaheadDays = 3): array
    {
        $target = ($date ? Carbon::instance($date) : Carbon::now('Africa/Nairobi'))
            ->copy()
            ->setTimezone('Africa/Nairobi')
            ->startOfDay();

        $year = (int) $target->year;
        $events = array_merge(
            $this->eventsForYear($year),
            $target->month === 12 ? $this->eventsForYear($year + 1) : []
        );

        $today = [];
        $upcoming = [];

        foreach ($events as $event) {
            if ($event['date_obj']->isSameDay($target)) {
                $today[] = $this->formatEvent($event, 0);
                continue;
            }

            $diff = (int) round($target->diffInDays($event['date_obj'], false));
            if ($diff > 0 && $diff <= $lookaheadDays) {
                $upcoming[] = $this->formatEvent($event, $diff);
            }
        }

        usort($upcoming, fn ($a, $b) => $a['days_away'] <=> $b['days_away']);

        return [
            'date' => $target->toDateString(),
            'formatted_date' => $target->format('l, j F Y'),
            'today' => $today,
            'upcoming' => $upcoming,
            'prompt_context' => $this->buildPromptContext($target->format('l, j F Y'), $today, $upcoming),
        ];
    }

    /**
     * Build a structured prompt context block for Gemini without forcing awkward connections.
     */
    protected function buildPromptContext(string $formattedDate, array $today, array $upcoming): string
    {
        $lines = [
            "Current Date in Nairobi, Kenya: {$formattedDate}.",
        ];

        if (! empty($today)) {
            $lines[] = 'Special Day / Holiday TODAY:';
            foreach ($today as $ev) {
                $lines[] = "- {$ev['name']} ({$ev['scope']} — {$ev['category']}): {$ev['angle']}";
            }
            $lines[] = 'Instruction: Naturally acknowledge or tie the article angle, examples, gifting/business readiness, or seasonal greeting to today\'s observance where it fits the technology topic organically.';
        }

        if (! empty($upcoming)) {
            $lines[] = 'Upcoming Kenyan / Global Dates Within the Next 3 Days:';
            foreach ($upcoming as $ev) {
                $when = $ev['days_away'] === 1 ? 'tomorrow' : "in {$ev['days_away']} days ({$ev['date']})";
                $lines[] = "- {$ev['name']} ({$when}, {$ev['scope']}): {$ev['angle']}";
            }
            if (empty($today)) {
                $lines[] = 'Instruction: Since this observance is just around the corner, subtly weave a helpful seasonal hook, buyer tip, or festive/business preparation angle if relevant to our readers.';
            }
        }

        if (empty($today) && empty($upcoming)) {
            $lines[] = 'No major Kenyan or global observance falls in the next 3 days — focus squarely on timely hardware, business IT, productivity, or enterprise insights relevant to the current month.';
        }

        return implode("\n", $lines);
    }

    protected function formatEvent(array $event, int $daysAway): array
    {
        return [
            'name' => $event['name'],
            'date' => $event['date_obj']->toDateString(),
            'scope' => $event['scope'],
            'category' => $event['category'],
            'angle' => $event['angle'],
            'days_away' => $daysAway,
        ];
    }

    protected function eventsForYear(int $year): array
    {
        $list = [];

        $add = function (Carbon $d, string $name, string $scope, string $category, string $angle) use (&$list) {
            $list[] = [
                'date_obj' => $d->copy()->startOfDay(),
                'name' => $name,
                'scope' => $scope,
                'category' => $category,
                'angle' => $angle,
            ];
        };

        $d = fn (int $m, int $day) => Carbon::createFromDate($year, $m, $day, 'Africa/Nairobi');

        // --- Kenyan National Holidays (Fixed) ---
        $add($d(1, 1), "New Year's Day", 'Kenya & Global', 'major_holiday', 'Fresh Q1 hardware upgrades, office tech setups, and productivity goals for the new year.');
        $add($d(5, 1), 'Labour Day', 'Kenya & Global', 'major_holiday', 'Empowering teams with ergonomic laptops, reliable workstations, and smarter workplace workflows.');
        $add($d(6, 1), 'Madaraka Day', 'Kenya', 'major_holiday', 'Celebrating Kenyan enterprise self-reliance, local SME innovation, and resilient digital infrastructure.');
        $add($d(10, 10), 'Mazingira Day (Kenya Green & Culture Day)', 'Kenya', 'major_holiday', 'Sustainable IT lifecycle, extending hardware lifespan via Certified Ex-UK laptops, and responsible e-waste practices.');
        $add($d(10, 20), 'Mashujaa Day', 'Kenya', 'major_holiday', 'Honouring Kenyan builders, founders, and IT teams powering schools, clinics, and businesses nationwide.');
        $add($d(12, 12), 'Jamhuri Day', 'Kenya', 'major_holiday', 'Kenya Independence milestone — digital transformation, local business resilience, and year-end IT planning.');
        $add($d(12, 25), 'Christmas Day', 'Kenya & Global', 'major_holiday', 'Festive tech gifting (laptops, Bluetooth speakers, accessories), holiday uptime for businesses, and warm seasonal wishes.');
        $add($d(12, 26), 'Utamaduni / Boxing Day', 'Kenya & Commonwealth', 'major_holiday', 'Post-Christmas gifting, family entertainment audio/laptops, and gearing up for January openings.');

        // --- Movable Christian / Easter Holidays (Kenya & Global) ---
        $easter = $this->computeEasterSunday($year);
        $add($easter->copy()->subDays(2), 'Good Friday', 'Kenya & Global', 'major_holiday', 'Long-weekend reliability checks, backup power readiness, and thoughtful business uptime planning.');
        $add($easter->copy()->addDay(), 'Easter Monday', 'Kenya & Global', 'major_holiday', 'Post-holiday business resumption and mobile productivity gear for hybrid teams.');

        // --- Movable Islamic & Cultural Holidays (Observed in Kenya) ---
        $movableKenya = [
            2025 => [['03-31', 'Eid al-Fitr'], ['06-07', 'Eid al-Adha'], ['10-20', 'Diwali']],
            2026 => [['03-20', 'Eid al-Fitr'], ['05-27', 'Eid al-Adha'], ['11-08', 'Diwali']],
            2027 => [['03-10', 'Eid al-Fitr'], ['05-17', 'Eid al-Adha'], ['10-29', 'Diwali']],
            2028 => [['02-27', 'Eid al-Fitr'], ['05-05', 'Eid al-Adha'], ['10-17', 'Diwali']],
            2029 => [['02-15', 'Eid al-Fitr'], ['04-24', 'Eid al-Adha'], ['11-05', 'Diwali']],
            2030 => [['02-05', 'Eid al-Fitr'], ['04-14', 'Eid al-Adha'], ['10-26', 'Diwali']],
        ];
        foreach ($movableKenya[$year] ?? [] as [$mmdd, $title]) {
            [$m, $day] = array_map('intval', explode('-', $mmdd));
            $scope = str_contains($title, 'Eid') ? 'Kenya & Global' : 'Kenya & Cultural';
            $add($d($m, $day), $title, $scope, 'major_holiday', 'Celebrating community, family gifting, and dependable tech/audio gear for gatherings and small businesses.');
        }

        // --- Global Cultural, Awareness & Retail Days ---
        $add($d(1, 24), 'International Day of Education', 'Global', 'awareness', 'Student & campus laptops, durable Ex-UK study machines, and school lab deployments.');
        $add($d(1, 28), 'Data Privacy Day', 'Global', 'tech_awareness', 'Enterprise data protection, encrypted SSD storage, secure Windows Pro endpoints, and server backup best practices.');
        $add($d(2, 14), "Valentine's Day", 'Global', 'cultural_retail', 'Thoughtful tech & lifestyle gifts: sleek ultrabooks, XDOBO/portable Bluetooth speakers, and creator accessories.');
        $add($d(3, 8), "International Women's Day", 'Global', 'awareness', 'Empowering women entrepreneurs, engineers, creatives, and leaders with dependable tools and tech.');
        $add($d(3, 31), 'World Backup Day', 'Global', 'tech_awareness', 'Disaster recovery, RAID server storage, NAS/server redundancy, and protecting SME business data.');
        $add($d(4, 22), 'Earth Day', 'Global', 'awareness', 'Circular economy & greener computing with energy-efficient hardware and Grade-A Ex-UK business laptops.');

        // Mother's Day: 2nd Sunday of May
        $add($this->nthWeekdayOfMonth($year, 5, Carbon::SUNDAY, 2), "Mother's Day", 'Kenya & Global', 'cultural_retail', 'Practical, empowering gifts for mums — lightweight laptops for entrepreneurs, home speakers, and ergonomic setups.');

        $add($d(5, 17), 'World Telecommunication & Information Society Day', 'Global', 'tech_awareness', 'Enterprise networking, server infrastructure, and fast hybrid connectivity across East Africa.');
        $add($d(6, 5), 'World Environment Day', 'Global', 'awareness', 'Cutting IT carbon footprint via certified refurbishment and low-power enterprise hardware.');
        $add($d(6, 16), 'Day of the African Child', 'Africa & Kenya', 'awareness', 'Equitable digital learning access, classroom computing, and affordable student laptops.');

        // Father's Day: 3rd Sunday of June
        $add($this->nthWeekdayOfMonth($year, 6, Carbon::SUNDAY, 3), "Father's Day", 'Kenya & Global', 'cultural_retail', 'Upgrading dads\' workstations, rugged ThinkPads, monitors, or bold portable speakers.');

        $add($d(8, 12), 'International Youth Day', 'Global', 'awareness', 'Creator rigs, coding laptops, campus tech, and affordable audio gear for Kenya\'s young innovators.');
        $add($d(10, 5), "World Teachers' Day", 'Kenya & Global', 'awareness', 'Dependable presentation laptops, EdTech readiness, and classroom audio solutions.');
        $add($d(11, 11), 'Singles Day (11.11 Tech Deals)', 'Global', 'shopping_event', 'High-value self-upgrades on laptops, storage, and audio systems.');
        $add($d(11, 19), "International Men's Day", 'Global', 'awareness', 'Spotlight on modern work-life productivity, mobile executives, rugged laptops, and studio/leisure audio.');

        // Black Friday: Friday after 4th Thursday of November (US Thanksgiving + 1 day)
        $thanksgiving = $this->nthWeekdayOfMonth($year, 11, Carbon::THURSDAY, 4);
        $blackFriday = $thanksgiving->copy()->addDay();
        $add($blackFriday, 'Black Friday', 'Global & Kenya Retail', 'shopping_event', 'Smart buyer guide to spotting genuine value vs hype on laptops, servers, and speakers during Black Friday promos.');
        $add($blackFriday->copy()->addDays(3), 'Cyber Monday', 'Global & Kenya Retail', 'shopping_event', 'Online IT procurement tips, workstation upgrades, and checking hardware warranty specs before buying online.');

        $add($d(12, 24), 'Christmas Eve', 'Kenya & Global', 'seasonal', 'Last-minute festive tech & speaker gift ideas and holiday business continuity.');
        $add($d(12, 31), "New Year's Eve", 'Kenya & Global', 'seasonal', 'Year-in-review tech lessons and preparing office hardware budgets for January.');

        return $list;
    }

    protected function nthWeekdayOfMonth(int $year, int $month, int $weekday, int $nth): Carbon
    {
        $date = Carbon::createFromDate($year, $month, 1, 'Africa/Nairobi')->startOfDay();
        while ((int) $date->dayOfWeek !== $weekday) {
            $date->addDay();
        }
        if ($nth > 1) {
            $date->addWeeks($nth - 1);
        }

        return $date;
    }

    /**
     * Anonymous Gregorian Meeus/Jones/Butcher algorithm for Easter Sunday.
     */
    protected function computeEasterSunday(int $year): Carbon
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::createFromDate($year, $month, $day, 'Africa/Nairobi')->startOfDay();
    }
}
