<?php

namespace Opensaucesystems\Lxd\Tests;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Http\Adapter\Guzzle7\Client as GuzzleAdapter;
use Opensaucesystems\Lxd\Client;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;

class Psr17ClientTest extends TestCase
{
    public function testReadsAnOperationOnTheConfiguredHost(): void
    {
        $handler = new MockHandler([$this->response(['id' => 'op-123'])]);
        $client = $this->client($handler);
        $client->setUrl('https://new-lxd.invalid:9443');

        self::assertSame(['id' => 'op-123'], $client->operations->info('op-123'));
        self::assertSame('GET', $handler->getLastRequest()->getMethod());
        self::assertSame(
            'https://new-lxd.invalid:9443/1.0/operations/op-123?project=demo',
            (string) $handler->getLastRequest()->getUri()
        );
    }

    public function testSendsTheJsonBodyForAnInstanceStateChange(): void
    {
        $handler = new MockHandler([
            $this->response(['api_extensions' => ['virtual-machines']]),
            $this->response(['id' => 'op-123'])
        ]);
        $client = $this->client($handler);

        self::assertSame(['id' => 'op-123'], $client->instances->start('example'));
        $request = $handler->getLastRequest();
        self::assertSame('PUT', $request->getMethod());
        self::assertSame('https://lxd.invalid:8443/1.0/instances/example/state?project=demo', (string) $request->getUri());
        self::assertSame(
            ['action' => 'start', 'timeout' => 30, 'force' => true, 'stateful' => false],
            json_decode((string) $request->getBody(), true)
        );
    }

    public function testCanCacheAnLxdResponse(): void
    {
        $handler = new MockHandler([$this->response(['id' => 'op-123'], ['Cache-Control' => 'max-age=300'])]);
        $client = $this->client($handler);
        $item = $this->getMockBuilder(CacheItemInterface::class)->getMock();
        $item->expects(self::once())->method('isHit')->willReturn(false);
        $pool = $this->getMockBuilder(CacheItemPoolInterface::class)->getMock();
        $pool->expects(self::once())->method('getItem')->willReturn($item);
        $pool->expects(self::once())->method('save')->with($item)->willReturn(true);
        $client->addCache($pool);

        self::assertSame(['id' => 'op-123'], $client->operations->info('op-123'));
    }

    private function client(MockHandler $handler): Client
    {
        $guzzle = new GuzzleClient(['handler' => HandlerStack::create($handler)]);

        return new Client(new GuzzleAdapter($guzzle), '1.0', 'https://lxd.invalid:8443', 'demo');
    }

    private function response(array $metadata, array $headers = []): Response
    {
        return new Response(200, $headers + ['Content-Type' => 'application/json'], json_encode(['metadata' => $metadata]));
    }
}
