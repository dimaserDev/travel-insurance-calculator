<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Fake CBR server for the test container (http_client.mock_response_factory):
 * answers queued responses in order and remembers what was requested.
 */
final class FakeCbrResponseFactory
{
    public const string FIXTURES_DIR = __DIR__.'/../Fixtures/Cbr';

    /** @var list<MockResponse> */
    private array $queue = [];

    /** @var list<string> */
    private array $requestedUrls = [];

    public static function fixture(string $fileName): MockResponse
    {
        $body = file_get_contents(self::FIXTURES_DIR.'/'.$fileName);
        if (false === $body) {
            throw new \RuntimeException(\sprintf('CBR fixture "%s" not found.', $fileName));
        }

        return new MockResponse($body, ['response_headers' => ['Content-Type' => 'application/xml; charset=windows-1251']]);
    }

    public function respondWith(MockResponse ...$responses): void
    {
        array_push($this->queue, ...$responses);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function __invoke(string $method, string $url, array $options = []): ResponseInterface
    {
        $this->requestedUrls[] = $url;

        return array_shift($this->queue) ?? throw new \LogicException(\sprintf('Unexpected HTTP request: %s %s.', $method, $url));
    }

    public function requestCount(): int
    {
        return \count($this->requestedUrls);
    }

    public function lastRequestedUrl(): ?string
    {
        return [] === $this->requestedUrls ? null : $this->requestedUrls[\count($this->requestedUrls) - 1];
    }
}
