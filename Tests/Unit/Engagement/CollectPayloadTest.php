<?php

declare(strict_types=1);

namespace Datamints\Analytics\Tests\Unit\Engagement;

use Datamints\Analytics\Engagement\CollectPayload;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CollectPayloadTest extends TestCase
{
    #[Test]
    public function parsesValidPayload(): void
    {
        $p = CollectPayload::fromJson('{"p":12,"l":1,"t":84210,"s":75,"d":90000,"e":[["download","broschuere"]]}');
        self::assertNotNull($p);
        self::assertSame(12, $p->pageId);
        self::assertSame(1, $p->languageId);
        self::assertSame(84210, $p->engagedMs);
        self::assertSame(75, $p->maxScroll);
        self::assertSame(90000, $p->sinceLoadMs);
        self::assertSame([['download', 'broschuere']], $p->events);
    }

    #[Test]
    public function rejectsOversizedBody(): void
    {
        $body = '{"p":1,"d":1,"x":"' . str_repeat('a', 4097 - 17) . '"}';
        self::assertSame(4097, strlen($body));
        self::assertNull(CollectPayload::fromJson($body));
    }

    #[Test]
    public function rejectsInvalidJson(): void
    {
        self::assertNull(CollectPayload::fromJson('{nope'));
        self::assertNull(CollectPayload::fromJson('"str"'));
    }

    #[Test]
    public function rejectsMissingPageId(): void
    {
        self::assertNull(CollectPayload::fromJson('{"d":10}'));
        self::assertNull(CollectPayload::fromJson('{"p":0,"d":10}'));
        self::assertNull(CollectPayload::fromJson('{"p":-3,"d":10}'));
        self::assertNull(CollectPayload::fromJson('{"p":"x","d":10}'));
    }

    #[Test]
    public function rejectsMissingDuration(): void
    {
        self::assertNull(CollectPayload::fromJson('{"p":1}'));
    }

    #[Test]
    public function clampsOutOfRangeValues(): void
    {
        $p = CollectPayload::fromJson('{"p":1,"t":-5,"s":250,"d":99999999,"l":-2}');
        self::assertNotNull($p);
        self::assertSame(0, $p->engagedMs);
        self::assertSame(100, $p->maxScroll);
        self::assertSame(14400000, $p->sinceLoadMs);
        self::assertSame(0, $p->languageId);
        $p = CollectPayload::fromJson('{"p":1,"t":99999999,"d":5}');
        self::assertSame(14400000, $p->engagedMs);
        self::assertSame(0, $p->maxScroll);
    }

    #[Test]
    public function dropsInvalidEventSlugs(): void
    {
        $p = CollectPayload::fromJson('{"p":1,"d":1,"e":[["CTA","x"],["cta","<script>"],["cta"],["a","b","c"],["ok",1],"x",["cta","go"]]}');
        self::assertNotNull($p);
        self::assertSame([['cta', 'go']], $p->events);
    }

    #[Test]
    public function limitsEventsTo20(): void
    {
        $events = [];
        for ($i = 0; $i < 25; $i++) {
            $events[] = ['cta', 'e' . $i];
        }
        $p = CollectPayload::fromJson(json_encode(['p' => 1, 'd' => 1, 'e' => $events]));
        self::assertNotNull($p);
        self::assertCount(20, $p->events);
        self::assertSame(['cta', 'e19'], $p->events[19]);
    }
}
