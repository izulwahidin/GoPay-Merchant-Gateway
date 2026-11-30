<?php

declare(strict_types=1);

use GopayGateway\Service\GobizAppVersion;
use GopayGateway\Service\GobizService;

final class GobizServiceTest extends AppTestCase
{
    public function testRequestOtpSendsNationalNumberAndSeparateCountryCode(): void
    {
        $fake = new FakeHttpClient();
        $gobiz = $this->gobiz($fake);
        $fake->push(200, ['data' => ['otp_token' => 'OTP-X', 'otp_length' => 4, 'otp_duration' => 720]]);

        $result = $gobiz->requestOtp('6285753384846');

        self::assertSame('OTP-X', $result['otp_token']);
        $calls = $fake->callsTo('goid/login/request');
        self::assertCount(1, $calls);
        self::assertSame('85753384846', $calls[0]['body']['phone_number']);
        self::assertSame('62', $calls[0]['body']['country_code']);
        self::assertStringNotContainsString('62', $calls[0]['body']['phone_number']);
    }

    public function testRequestOtpAcceptsLeadingZeroFormat(): void
    {
        $fake = new FakeHttpClient();
        $gobiz = $this->gobiz($fake);
        $fake->push(200, ['data' => ['otp_token' => 'OTP-Y']]);

        $gobiz->requestOtp('085753384846');

        self::assertSame('85753384846', $fake->callsTo('goid/login/request')[0]['body']['phone_number']);
    }

    public function testSameUniqueIdIsUsedForRequestAndVerify(): void
    {
        $fake = new FakeHttpClient();
        $gobiz = $this->gobiz($fake);
        $fake->push(200, ['data' => ['otp_token' => 'OTP-X']]);
        $fake->push(200, ['data' => ['access_token' => 'ACCESS', 'refresh_token' => 'REFRESH']]);

        $gobiz->requestOtp('6285753384846', 'device-fixed-id');
        $gobiz->verifyOtp('6285753384846', 'OTP-X', '1234', 'device-fixed-id');

        foreach ($fake->calls as $call) {
            self::assertSame('device-fixed-id', $call['headers']['x-uniqueid']);
            self::assertNotEmpty($call['headers']['x-appversion']);
        }
    }

    public function testOutdatedVersionIsAutoDetectedCachedAndRetried(): void
    {
        $fake = new FakeHttpClient();
        $app = $this->makeApp($fake);
        $dir = sys_get_temp_dir() . '/gopay-version-' . bin2hex(random_bytes(6));
        $version = new GobizAppVersion($fake, $dir);
        $gobiz = new GobizService($app->config, $fake, $version);

        $fake->push(401, ['errors' => [['message' => 'Harap perbarui versi aplikasi resmi Anda dan coba masuk lagi.']]]);
        $fake->push(200, '<html><script>const v = "platform-v9.9.9-abcdef";</script></html>');
        $fake->push(200, ['data' => ['otp_token' => 'OTP-NEW']]);

        $result = $gobiz->requestOtp('6285753384846', 'device-id');

        self::assertSame('OTP-NEW', $result['otp_token']);
        self::assertSame('platform-v9.9.9-abcdef', $version->get());
        $calls = $fake->callsTo('goid/login/request');
        self::assertCount(2, $calls);
        self::assertSame('platform-v9.9.9-abcdef', $calls[1]['headers']['x-appversion']);
        self::assertSame('device-id', $calls[1]['headers']['x-uniqueid']);

        @unlink($dir . '/gobiz_app_version.json');
    }

    public function testNationalPhoneAcceptsAllCommonPrefixes(): void
    {
        $gobiz = $this->gobiz(new FakeHttpClient());

        self::assertSame('85753384846', $gobiz->nationalPhone('085753384846'));
        self::assertSame('85753384846', $gobiz->nationalPhone('6285753384846'));
        self::assertSame('85753384846', $gobiz->nationalPhone('+62 857-5338-4846'));
        self::assertSame('85753384846', $gobiz->nationalPhone('+6285753384846'));
    }

    public function testRefreshTokenSendsNationalNumber(): void
    {
        $fake = new FakeHttpClient();
        $gobiz = $this->gobiz($fake);
        $fake->push(200, ['access_token' => 'NEW', 'refresh_token' => 'NEW-R']);

        $tokens = $gobiz->refreshTokens('OLD-R', '+628123456789');

        self::assertSame('NEW', $tokens['access_token']);
        $calls = $fake->callsTo('goid/token');
        self::assertSame('8123456789', $calls[0]['body']['data']['phone_number']);
        self::assertSame('62', $calls[0]['body']['data']['country_code']);
    }

    public function testVerifyOtpPayloadMatchesGoBizContract(): void
    {
        $fake = new FakeHttpClient();
        $gobiz = $this->gobiz($fake);
        $fake->push(200, ['data' => ['access_token' => 'ACCESS', 'refresh_token' => 'REFRESH']]);

        $tokens = $gobiz->verifyOtp('6285753384846', 'OTP-X', '1234');

        self::assertSame('ACCESS', $tokens['access_token']);
        $body = $fake->callsTo('goid/token')[0]['body'];
        self::assertSame('otp', $body['grant_type']);
        self::assertSame(['otp' => '1234', 'otp_token' => 'OTP-X'], $body['data']);
    }

    private function gobiz(FakeHttpClient $fake): GobizService
    {
        $app = $this->makeApp($fake);

        return new GobizService($app->config, $fake);
    }
}
