<?php

declare(strict_types=1);

namespace GopayGateway\Service;

use RuntimeException;

/** EMVCo / QRIS TLV manipulation with CRC16-CCITT (init 0xFFFF, poly 0x1021). */
final class QrisService
{
    /** Calculate the four-character EMVCo checksum for a payload. */
    public function crc16(string $payload): string
    {
        $crc = 0xFFFF;
        $length = strlen($payload);

        for ($i = 0; $i < $length; $i++) {
            $crc ^= ord($payload[$i]) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = ($crc & 0x8000) !== 0
                    ? (($crc << 1) ^ 0x1021) & 0xFFFF
                    : ($crc << 1) & 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    /** Turn a merchant's static QRIS into a dynamic, amount-bearing QRIS. */
    public function generateDynamic(string $staticTemplate, int|string $amount): string
    {
        $payload = trim($staticTemplate);
        if ($payload === '') {
            throw new RuntimeException('QRIS statis belum dikonfigurasi');
        }

        $crcIndex = strpos($payload, '6304');
        if ($crcIndex !== false) {
            $payload = substr($payload, 0, $crcIndex);
        }

        /** @var list<array{tag: string, value: string}> $tags */
        $tags = [];
        $offset = 0;
        $length = strlen($payload);
        while ($offset < $length) {
            $tag = substr($payload, $offset, 2);
            $valueLength = (int) substr($payload, $offset + 2, 2);
            if (strlen($tag) < 2 || !ctype_digit(substr($payload, $offset + 2, 2))) {
                throw new RuntimeException('Format QRIS statis tidak valid');
            }
            $tags[] = ['tag' => $tag, 'value' => substr($payload, $offset + 4, $valueLength)];
            $offset += 4 + $valueLength;
        }

        $amountString = (string) (int) $amount;
        $rewritten = [];
        $hasAmount = false;
        foreach ($tags as $tag) {
            if ($tag['tag'] === '01') {
                // 11 = static, 12 = dynamic.
                $rewritten[] = ['tag' => '01', 'value' => '12'];
            } elseif ($tag['tag'] === '54') {
                $rewritten[] = ['tag' => '54', 'value' => $amountString];
                $hasAmount = true;
            } elseif ($tag['tag'] === '58' && !$hasAmount) {
                $rewritten[] = ['tag' => '54', 'value' => $amountString];
                $hasAmount = true;
                $rewritten[] = $tag;
            } else {
                $rewritten[] = $tag;
            }
        }
        if (!$hasAmount) {
            $rewritten[] = ['tag' => '54', 'value' => $amountString];
        }

        $result = '';
        foreach ($rewritten as $tag) {
            $result .= $tag['tag'] . str_pad((string) strlen($tag['value']), 2, '0', STR_PAD_LEFT) . $tag['value'];
        }
        $result .= '6304';

        return $result . $this->crc16($result);
    }

    /** Verify a static QRIS payload's trailing checksum. */
    public function isValidStatic(string $payload): bool
    {
        $payload = trim($payload);
        if (strlen($payload) < 8 || !str_ends_with(substr($payload, 0, -4), '6304')) {
            return false;
        }

        return strtoupper(substr($payload, -4)) === $this->crc16(substr($payload, 0, -4));
    }
}
