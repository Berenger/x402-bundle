<?php

declare(strict_types=1);

namespace X402\Bundle\Tests\Response;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;
use X402\Bundle\EventSubscriber\PaymentSubscriber;
use X402\Bundle\Payment\PaymentRequirements;
use X402\Bundle\Payment\ResourceInfo;
use X402\Bundle\Response\PaymentRequiredResponseBuilder;

final class PaymentRequiredResponseBuilderTest extends TestCase
{
    public function testBuilds402Response(): void
    {
        $resource = new ResourceInfo(
            url: 'https://api.example.com/api/premium',
            description: 'Premium content',
            mimeType: 'application/json',
        );

        $requirements = new PaymentRequirements(
            scheme: 'exact',
            network: 'eip155:84532',
            asset: '0xUSDC',
            amount: '1000',
            payTo: '0xRecipient',
            maxTimeoutSeconds: 60,
            extra: ['name' => 'USDC', 'version' => '2'],
        );

        $response = (new PaymentRequiredResponseBuilder())->build($resource, [$requirements]);

        self::assertSame(Response::HTTP_PAYMENT_REQUIRED, $response->getStatusCode());
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertTrue($response->headers->has(PaymentSubscriber::PAYMENT_REQUIRED_HEADER));

        /** @var array<string, mixed> $data */
        $data = json_decode($response->getContent() ?: '', true);

        self::assertSame(2, $data['x402Version']);
        self::assertArrayHasKey('resource', $data);
        self::assertSame('https://api.example.com/api/premium', $data['resource']['url']);
        self::assertSame('Premium content', $data['resource']['description']);
        self::assertArrayHasKey('accepts', $data);
        self::assertCount(1, $data['accepts']);

        /** @var array<string, mixed> $accept */
        $accept = $data['accepts'][0];
        self::assertSame('exact', $accept['scheme']);
        self::assertSame('eip155:84532', $accept['network']);
        self::assertSame('0xUSDC', $accept['asset']);
        self::assertSame('1000', $accept['amount']);
        self::assertSame('0xRecipient', $accept['payTo']);
        self::assertSame(60, $accept['maxTimeoutSeconds']);
        self::assertSame(['name' => 'USDC', 'version' => '2'], $accept['extra']);
        self::assertArrayNotHasKey('error', $data);
    }

    public function testBuildsErrorResponse(): void
    {
        $resource = new ResourceInfo(url: 'https://api.example.com/api/premium');
        $requirements = new PaymentRequirements(
            scheme: 'exact',
            network: 'eip155:84532',
            asset: '0xUSDC',
            amount: '1000',
            payTo: '0xRecipient',
            maxTimeoutSeconds: 60,
        );

        $response = (new PaymentRequiredResponseBuilder())->build(
            $resource,
            [$requirements],
            'Invalid payment',
            Response::HTTP_BAD_REQUEST,
        );

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());

        /** @var array<string, mixed> $data */
        $data = json_decode($response->getContent() ?: '', true);
        self::assertSame('Invalid payment', $data['error']);
    }
}
