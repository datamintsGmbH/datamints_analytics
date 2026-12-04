<?php

declare(strict_types=1);

namespace Datamints\Analytics\Service;

/**
 * Turns raw per-visitor pageview events into aggregated "from this page,
 * visitors next went to that page" transition counts - the basis for the
 * "Naechste Seiten" section on the Analytics module.
 *
 * Deliberately plain PHP instead of a SQL window function (LAG()): TYPO3 11.5
 * still supports MySQL 5.7 (common on shared hosting), which has no
 * window function support, so this needs to work without relying on one.
 */
class PageTransitionAggregator
{
    /** A view/session counts as "gelesen" at this engaged time (ms) ... */
    public const READ_ENGAGED_MS = 30000;

    /** ... or at this scroll depth (percent). */
    public const READ_SCROLL_PERCENT = 75;

    /**
     * @param array<int, array{visitor_hash: string, page_id: int, request_time: int}> $events
     * @return array<int, array{from_page_id: int, to_page_id: int, hits: int}>
     */
    public function buildTransitions(array $events): array
    {
        $hitsByPair = [];
        foreach ($this->collapsedPageSequencesByVisitor($events) as $steps) {
            $pageIds = array_column($steps, 'page_id');
            $stepCount = count($pageIds);
            for ($i = 0; $i < $stepCount; $i++) {
                $toPageId = $i + 1 < $stepCount ? $pageIds[$i + 1] : 0;
                $key = $pageIds[$i] . ':' . $toPageId;
                $hitsByPair[$key] = ($hitsByPair[$key] ?? 0) + 1;
            }
        }

        $transitions = [];
        foreach ($hitsByPair as $key => $hits) {
            [$fromPageId, $toPageId] = explode(':', $key);
            $transitions[] = [
                'from_page_id' => (int)$fromPageId,
                'to_page_id' => (int)$toPageId,
                'hits' => $hits,
            ];
        }

        return $transitions;
    }

    /**
     * "Bounce" here means: this visitor's entry page for the day was also their
     * only page for the day (consecutive reloads of the entry page don't count
     * as a second page - same collapsing rule as buildTransitions()).
     *
     * @param array<int, array{visitor_hash: string, page_id: int, request_time: int, engaged_ms?: ?int, max_scroll?: ?int}> $events
     * @return array<int, array{sessions: int, bounces: int, sessions_measured: int, bounces_measured: int, bounces_engaged: int}> keyed by entry page_id
     */
    public function buildEntryPageStats(array $events): array
    {
        $statsByPage = [];
        foreach ($this->collapsedPageSequencesByVisitor($events) as $steps) {
            $entry = $steps[0];
            $entryPageId = $entry['page_id'];
            if (!isset($statsByPage[$entryPageId])) {
                $statsByPage[$entryPageId] = [
                    'sessions' => 0,
                    'bounces' => 0,
                    'sessions_measured' => 0,
                    'bounces_measured' => 0,
                    'bounces_engaged' => 0,
                ];
            }
            $isBounce = count($steps) === 1;
            $isMeasured = $entry['engaged_ms'] !== null;
            $statsByPage[$entryPageId]['sessions']++;
            if ($isBounce) {
                $statsByPage[$entryPageId]['bounces']++;
            }
            if ($isMeasured) {
                $statsByPage[$entryPageId]['sessions_measured']++;
                if ($isBounce) {
                    $statsByPage[$entryPageId]['bounces_measured']++;
                    if (($entry['engaged_ms'] >= self::READ_ENGAGED_MS)
                        || ($entry['max_scroll'] !== null && $entry['max_scroll'] >= self::READ_SCROLL_PERCENT)
                    ) {
                        $statsByPage[$entryPageId]['bounces_engaged']++;
                    }
                }
            }
        }

        return $statsByPage;
    }

    /**
     * Groups events per visitor, sorts them by request_time (input order as a
     * stable tiebreaker), and collapses consecutive reloads of the same page
     * into a single step - shared by buildTransitions() and buildEntryPageStats().
     *
     * @param array<int, array{visitor_hash: string, page_id: int, request_time: int}> $events
     * @return array<string, array<int, array{page_id: int, engaged_ms: ?int, max_scroll: ?int}>> visitor_hash => time-ordered, collapsed steps (engaged_ms/max_scroll = max over collapsed reloads, null if all null)
     */
    private function collapsedPageSequencesByVisitor(array $events): array
    {
        $eventsByVisitor = [];
        foreach ($events as $index => $event) {
            $eventsByVisitor[$event['visitor_hash']][] = [$event['request_time'], $index, (int)$event['page_id'], $event['engaged_ms'] ?? null, $event['max_scroll'] ?? null];
        }

        $sequencesByVisitor = [];
        foreach ($eventsByVisitor as $visitorHash => $visitorEvents) {
            // $a[1]/$b[1] (the original array index) is a secondary sort key
            // purely to keep this sort stable: two events with an identical
            // request_time must stay in their original (insertion) order, but
            // usort()'s stability is not guaranteed by the language across all
            // PHP versions, so we enforce it explicitly instead of relying on it.
            usort($visitorEvents, static function (array $a, array $b): int {
                return $a[0] <=> $b[0] ?: $a[1] <=> $b[1];
            });

            $steps = [];
            foreach ($visitorEvents as $event) {
                $last = count($steps) - 1;
                if ($last < 0 || $steps[$last]['page_id'] !== $event[2]) {
                    $steps[] = ['page_id' => $event[2], 'engaged_ms' => $event[3], 'max_scroll' => $event[4]];
                    continue;
                }
                foreach ([3 => 'engaged_ms', 4 => 'max_scroll'] as $position => $key) {
                    if ($event[$position] !== null) {
                        $steps[$last][$key] = max($steps[$last][$key] ?? 0, $event[$position]);
                    }
                }
            }

            $sequencesByVisitor[$visitorHash] = $steps;
        }

        return $sequencesByVisitor;
    }
}
