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

    public function testSequence6304InsideMerchantValueDoesNotTruncatePayload(): void
    {
        $account = 'ID.CO.QRIS.WWW6304X';
        $tlv = '00020101021151' . str_pad((string) strlen($account), 2, '0', STR_PAD_LEFT)
            . $account . '5204000053033605802ID5909TESTMERCH6007JAKARTA6304';
        $static = $tlv . $this->service->crc16($tlv);

        $dynamic = $this->service->generateDynamic($static, 25000);

        self::assertStringContainsString($account, $dynamic);
        self::assertSame($this->service->crc16(substr($dynamic, 0, -4)), substr($dynamic, -4));
    }

    public function testGeneratedTagsAreInAscendingOrder(): void
    {
        $tlv = '0002010102115204000053033605909TESTMERCH6007JAKARTA62030126304';
        $static = $tlv . $this->service->crc16($tlv);

        $dynamic = $this->service->generateDynamic($static, 25000);

        $tags = [];
        for ($offset = 0; $offset < strlen($dynamic); $offset += 4 + (int) substr($dynamic, $offset + 2, 2)) {
            $tags[] = substr($dynamic, $offset, 2);
        }
        $sorted = $tags;
        sort($sorted);
        self::assertSame($sorted, $tags);
        self::assertLessThan(strpos($dynamic, '5909TESTMERCH'), strpos($dynamic, '540525000'));
    }

    public function testUniqueReferenceIsInjectedIntoTAdditionalData(): void
    {
        $tlv = '000201010211520400005303360540125802ID5909TESTMERCH6007JAKARTA62070703A016304';
        $static = $tlv . $this->service->crc16($tlv);
        $dynamic = $this->service->generateDynamic($static, 25000, 'TRX-ABC123');
        $tags = $this->service->parse($dynamic);

        self::assertStringContainsString('TRX-ABC123', $tags['62']);
        self::assertStringContainsString('0703A01', $tags['62']);
        self::assertSame($this->service->crc16(substr($dynamic, 0, -4)), substr($dynamic, -4));
    }

    public function testStaticSourceWithAmountTagIsStillAccepted(): void
    {
        $tlv = '000201010211520400005303360540125802ID5909TESTMERCH6007JAKARTA6304';
        $static = $tlv . $this->service->crc16($tlv);

        self::assertTrue($this->service->isStatic($static));
        self::assertTrue($this->service->isValidStatic($static));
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
