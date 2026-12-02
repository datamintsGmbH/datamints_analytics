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
    /**
     * @param array<int, array{visitor_hash: string, page_id: int, request_time: int}> $events
     * @return array<int, array{from_page_id: int, to_page_id: int, hits: int}>
     */
    public function buildTransitions(array $events): array
    {
        $hitsByPair = [];
        foreach ($this->collapsedPageSequencesByVisitor($events) as $pageIds) {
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
     * @param array<int, array{visitor_hash: string, page_id: int, request_time: int}> $events
     * @return array<int, array{sessions: int, bounces: int}> keyed by entry page_id
     */
    public function buildEntryPageStats(array $events): array
    {
        $statsByPage = [];
        foreach ($this->collapsedPageSequencesByVisitor($events) as $pageIds) {
            $entryPageId = $pageIds[0];
            if (!isset($statsByPage[$entryPageId])) {
                $statsByPage[$entryPageId] = ['sessions' => 0, 'bounces' => 0];
            }
            $statsByPage[$entryPageId]['sessions']++;
            if (count($pageIds) === 1) {
                $statsByPage[$entryPageId]['bounces']++;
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
     * @return array<string, int[]> visitor_hash => time-ordered, collapsed page_id sequence
     */
    private function collapsedPageSequencesByVisitor(array $events): array
    {
        $eventsByVisitor = [];
        foreach ($events as $index => $event) {
            $eventsByVisitor[$event['visitor_hash']][] = [$event['request_time'], $index, (int)$event['page_id']];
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

            $pageIds = [];
            foreach ($visitorEvents as $event) {
                if ($pageIds === [] || end($pageIds) !== $event[2]) {
                    $pageIds[] = $event[2];
                }
            }

            $sequencesByVisitor[$visitorHash] = $pageIds;
        }

        return $sequencesByVisitor;
    }
}
