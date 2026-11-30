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
    public function generateDynamic(string $staticTemplate, int|string $amount, ?string $reference = null): string
    {
        $payload = trim($staticTemplate);
        if ($payload === '') {
            throw new RuntimeException('QRIS statis belum dikonfigurasi');
        }

        // Parse the whole TLV stream and drop only the trailing CRC tag.
        // Using strpos('6304') is unsafe: those characters may appear inside
        // a merchant account value and would truncate the payload early.
        /** @var list<array{tag: string, value: string}> $tags */
        $tags = [];
        $offset = 0;
        $length = strlen($payload);
        while ($offset < $length) {
            if ($length - $offset < 4) {
                throw new RuntimeException('Format QRIS statis tidak valid');
            }
            $tag = substr($payload, $offset, 2);
            $lengthText = substr($payload, $offset + 2, 2);
            if (!ctype_digit($lengthText)) {
                throw new RuntimeException('Format QRIS statis tidak valid');
            }
            $valueLength = (int) $lengthText;
            $value = substr($payload, $offset + 4, $valueLength);
            if (strlen($value) !== $valueLength) {
                throw new RuntimeException('Format QRIS statis tidak valid');
            }
            $tags[] = ['tag' => $tag, 'value' => $value];
            $offset += 4 + $valueLength;
        }
        if ($tags !== [] && end($tags)['tag'] === '63') {
            array_pop($tags);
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
            } elseif ($tag['tag'] === '62' && $reference !== null && $reference !== '') {
                $rewritten[] = ['tag' => '62', 'value' => $this->withReference($tag['value'], $reference)];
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

        // EMVCo requires tags in ascending order.
        usort($rewritten, static fn (array $a, array $b): int => strcmp($a['tag'], $b['tag']));

        $result = '';
        foreach ($rewritten as $tag) {
            $result .= $tag['tag'] . str_pad((string) strlen($tag['value']), 2, '0', STR_PAD_LEFT) . $tag['value'];
        }
        $result .= '6304';

        return $result . $this->crc16($result);
    }

    /**
     * Parse a QRIS TLV payload into [tag => value] (last entry wins).
     *
     * @return array<string, string>
     */
    public function parse(string $payload): array
    {
        $payload = trim($payload);
        $result = [];
        $offset = 0;
        $length = strlen($payload);
        while ($offset + 4 <= $length) {
            $tag = substr($payload, $offset, 2);
            $lengthText = substr($payload, $offset + 2, 2);
            if (!ctype_digit($lengthText)) {
                break;
            }
            $valueLength = (int) $lengthText;
            if ($offset + 4 + $valueLength > $length) {
                break;
            }
            $result[$tag] = substr($payload, $offset + 4, $valueLength);
            $offset += 4 + $valueLength;
        }

        return $result;
    }

    /** A valid source QRIS must have point-of-initiation 11 (static). */
    public function isStatic(string $payload): bool
    {
        return ($this->parse($payload)['01'] ?? '') === '11';
    }

    /** Inject a unique reference (sub-tag 50) into the additional-data template 62. */
    private function withReference(string $value, string $reference): string
    {
        $reference = substr($reference, 0, 25);
        $nested = [];
        $offset = 0;
        while ($offset + 4 <= strlen($value)) {
            $tag = substr($value, $offset, 2);
            $lengthText = substr($value, $offset + 2, 2);
            if (!ctype_digit($lengthText)) {
                // Unknown/custom format: keep it and append the reference.
                $nested = [];
                break;
            }
            $length = (int) $lengthText;
            if ($offset + 4 + $length > strlen($value)) {
                $nested = [];
                break;
            }
            if ($tag !== '50') {
                $nested[] = ['tag' => $tag, 'value' => substr($value, $offset + 4, $length)];
            }
            $offset += 4 + $length;
        }
        $nested[] = ['tag' => '50', 'value' => $reference];

        $result = '';
        foreach ($nested as $item) {
            $result .= $item['tag'] . str_pad((string) strlen($item['value']), 2, '0', STR_PAD_LEFT) . $item['value'];
        }

        return strlen($result) <= 99 ? $result : $value;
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
