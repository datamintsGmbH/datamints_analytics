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
        $body = '{"p":1,"d":1,"x":"' . str_repeat('a', 4097 - 20) . '"}';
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
        $p = CollectPayload::fromJson('{"p":1,"t":99999999,"d":99999999}');
        self::assertSame(14400000, $p->engagedMs);
        self::assertSame(0, $p->maxScroll);
    }

    #[Test]
    public function engagedTimeCannotExceedTimeSinceLoadPlusTolerance(): void
    {
        $p = CollectPayload::fromJson('{"p":1,"t":99999999,"d":5}');
        self::assertNotNull($p);
        self::assertSame(2005, $p->engagedMs);
        $p = CollectPayload::fromJson('{"p":1,"t":60000,"d":10000}');
        self::assertSame(12000, $p->engagedMs);
        $p = CollectPayload::fromJson('{"p":1,"t":11500,"d":10000}');
        self::assertSame(11500, $p->engagedMs);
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

    #[Test]
    public function dropsSlugWithTrailingNewline(): void
    {
        $p = CollectPayload::fromJson('{"p":1,"d":1,"e":[["cta\\n","x"],["cta","x\\n"],{"a":"cta","b":"x"}]}');
        self::assertNotNull($p);
        self::assertSame([], $p->events);
    }

    #[Test]
    public function rejectsNonIntegerPageId(): void
    {
        self::assertNull(CollectPayload::fromJson('{"p":1.5,"d":1}'));
        self::assertNull(CollectPayload::fromJson('{"p":"1.9","d":1}'));
        self::assertNull(CollectPayload::fromJson('{"p":1e30,"d":1}'));
        self::assertNull(CollectPayload::fromJson('{"p":4294967296,"d":1}'));
        self::assertNull(CollectPayload::fromJson('{"p":"12\\n","d":1}'));
        self::assertSame(12, CollectPayload::fromJson('{"p":"12","d":1}')?->pageId);
        self::assertSame(12, CollectPayload::fromJson('{"p":12.0,"d":1}')?->pageId);
        self::assertSame(4294967295, CollectPayload::fromJson('{"p":4294967295,"d":1}')?->pageId);
    }
}
