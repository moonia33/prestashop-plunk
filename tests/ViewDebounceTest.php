<?php

use PHPUnit\Framework\TestCase;
use PlunkConnect\Service\TrackingService;

final class ViewDebounceTest extends TestCase
{
    public function testDropsExpiredAndInvalidEntries(): void
    {
        $now = 1797848000;
        $map = ['1:a' => $now - 1801, '2:a' => $now - 1799, '3:a' => 'x'];
        $this->assertSame(['2:a' => $now - 1799], TrackingService::pruneViewDebounce($map, $now));
    }

    public function testKeepsOnlyNewestEntries(): void
    {
        $now = 1797848000;
        $map = [];
        for ($i = 0; $i < 50; ++$i) {
            $map[$i . ':abcdef12'] = $now - 50 + $i;
        }
        $pruned = TrackingService::pruneViewDebounce($map, $now);
        $this->assertCount(TrackingService::VIEW_DEBOUNCE_MAX, $pruned);
        $this->assertArrayHasKey('49:abcdef12', $pruned);
        $this->assertArrayNotHasKey('39:abcdef12', $pruned);
        $this->assertLessThan(400, strlen(json_encode($pruned)));
    }
}
