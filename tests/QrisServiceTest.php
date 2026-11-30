<?php

declare(strict_types=1);

use GopayGateway\Service\QrisService;
use PHPUnit\Framework\TestCase;

final class QrisServiceTest extends TestCase
{
    private QrisService $service;

    protected function setUp(): void
    {
        $this->service = new QrisService();
    }

    public function testCrc16IsStableAndUpperCaseHex(): void
    {
        $first = $this->service->crc16('000201010211');
        $second = $this->service->crc16('000201010211');

        self::assertSame($first, $second);
        self::assertMatchesRegularExpression('/^[0-9A-F]{4}$/', $first);
    }

    public function testStaticQrisChecksumIsVerified(): void
    {
        self::assertTrue($this->service->isValidStatic(AppTestCase::STATIC_QRIS));
        self::assertFalse($this->service->isValidStatic(substr(AppTestCase::STATIC_QRIS, 0, -1) . '0'));
    }

    public function testDynamicGenerationSwitchesStaticHintToDynamic(): void
    {
        $dynamic = $this->service->generateDynamic(AppTestCase::STATIC_QRIS, 25000);

        self::assertStringContainsString('010212', $dynamic);
        self::assertStringNotContainsString('010211', $dynamic);
    }

    public function testDynamicGenerationAddsAmountTagBeforeCountryTag(): void
    {
        $dynamic = $this->service->generateDynamic(AppTestCase::STATIC_QRIS, 25000);

        self::assertStringContainsString('540525000', $dynamic);
        self::assertLessThan(strpos($dynamic, '5802ID'), strpos($dynamic, '540525000'));
    }

    public function testGeneratedPayloadHasValidChecksum(): void
    {
        $dynamic = $this->service->generateDynamic(AppTestCase::STATIC_QRIS, 17500);

        self::assertSame($this->service->crc16(substr($dynamic, 0, -4)), substr($dynamic, -4));
        self::assertTrue($this->service->isValidStatic($dynamic));
    }

    public function testMalformedStaticQrisIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->service->generateDynamic('00020101XX0211', 1000);
    }

    public function testEmptyStaticQrisIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->service->generateDynamic('', 1000);
    }
}
