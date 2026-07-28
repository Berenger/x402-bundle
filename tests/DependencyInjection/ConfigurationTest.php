<?php

declare(strict_types=1);

namespace X402\Bundle\Tests\DependencyInjection;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use X402\Bundle\DependencyInjection\Configuration;

final class ConfigurationTest extends TestCase
{
    public function testValidConfiguration(): void
    {
        $config = $this->process([
            'facilitator_url' => 'https://facilitator.example.com',
            'pay_to' => '0xRecipient',
            'network' => 'eip155:84532',
            'asset' => '0xUSDC',
            'default_amount' => '1000',
            'settle' => 'before',
            'timeout' => 5.0,
            'replay_cache_ttl' => 600,
            'max_timeout_seconds' => 120,
            'asset_name' => 'USDC',
            'asset_version' => '2',
            'replay' => [
                'cache_pool' => 'cache.app',
                'lock_store' => 'app.custom_lock_store',
            ],
        ]);

        self::assertSame('https://facilitator.example.com', $config['facilitator_url']);
        self::assertSame('0xRecipient', $config['pay_to']);
        self::assertSame('eip155:84532', $config['network']);
        self::assertSame('0xUSDC', $config['asset']);
        self::assertSame('1000', $config['default_amount']);
        self::assertSame('before', $config['settle']);
        self::assertSame(5.0, $config['timeout']);
        self::assertSame(600, $config['replay_cache_ttl']);
        self::assertSame(120, $config['max_timeout_seconds']);
        self::assertSame('USDC', $config['asset_name']);
        self::assertSame('2', $config['asset_version']);
        self::assertSame('cache.app', $config['replay']['cache_pool']);
        self::assertSame('app.custom_lock_store', $config['replay']['lock_store']);
    }

    public function testDefaultValues(): void
    {
        $config = $this->process([
            'pay_to' => '0xRecipient',
        ]);

        self::assertNull($config['facilitator_url']);
        self::assertSame('eip155:84532', $config['network']);
        self::assertNull($config['asset']);
        self::assertNull($config['default_amount']);
        self::assertSame('after', $config['settle']);
        self::assertSame(10.0, $config['timeout']);
        self::assertSame(300, $config['replay_cache_ttl']);
        self::assertSame(60, $config['max_timeout_seconds']);
        self::assertNull($config['asset_name']);
        self::assertNull($config['asset_version']);
        self::assertSame('cache.app', $config['replay']['cache_pool']);
        self::assertNull($config['replay']['lock_store']);
    }

    #[DataProvider('invalidConfigurationProvider')]
    public function testInvalidConfiguration(array $input): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->process($input);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidConfigurationProvider(): iterable
    {
        yield 'missing pay_to' => [[]];

        yield 'empty pay_to' => [[
            'pay_to' => '',
        ]];

        yield 'invalid settle mode' => [[
            'pay_to' => '0xRecipient',
            'settle' => 'sometimes',
        ]];
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function process(array $config): array
    {
        return (new Processor())->processConfiguration(new Configuration(), [$config]);
    }
}
