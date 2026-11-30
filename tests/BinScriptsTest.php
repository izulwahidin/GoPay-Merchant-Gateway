<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class BinScriptsTest extends TestCase
{
    /**
     * CLI scripts are not loaded by the test suite, so a renamed/moved class
     * can survive here and only blow up when cron actually runs in production.
     */
    public function testCliScriptImportsResolve(): void
    {
        $bin = dirname(__DIR__) . '/bin';

        $scripts = glob($bin . '/*.php') ?: [];
        self::assertNotEmpty($scripts);

        foreach ($scripts as $script) {
            preg_match_all('/^use (GopayGateway[^;\r\n]+);/m', (string) file_get_contents($script), $matches);

            foreach ($matches[1] as $class) {
                $exists = class_exists($class) || enum_exists($class) || interface_exists($class);
                self::assertTrue($exists, "{$class} imported by {$script} does not exist");
            }
        }
    }
}
