<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\TestCase;

final class CartControllerTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;

    private static int $port = 0;

    public static function setUpBeforeClass(): void
    {
        self::$port = self::freePort();

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', '/dev/null', 'w'],
            2 => ['file', '/dev/null', 'w'],
        ];
        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, '-S', sprintf('127.0.0.1:%d', self::$port), '-t', 'web', 'web/index.php'],
            $descriptors,
            $pipes,
            dirname(__DIR__, 2),
        );

        if (!is_resource($process)) {
            self::fail('Cannot start the built-in PHP server');
        }

        self::$server = $process;
        if (isset($pipes[0])) {
            fclose($pipes[0]);
        }

        self::waitUntilReady();
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            self::$server = null;
        }
    }

    public function testCalculatesCartOverHttp(): void
    {
        $response = $this->request('POST', '/api/cart/calculate', [
            'customer' => ['registered' => true],
            'promoCode' => ' sport5 ',
            'delivery' => ['method' => 'courier'],
            'items' => [
                ['productId' => 'p-whey-900', 'quantity' => 1],
                ['productId' => 'p-bcaa-300', 'quantity' => 1],
                ['productId' => 'p-shaker-600', 'quantity' => 2],
            ],
        ]);

        self::assertSame(200, $response['status']);
        $this->assertJsonContentType($response['headers']);

        $data = $this->decode($response['body']);

        self::assertSame('RUB', $data['currency']);
        self::assertArrayHasKey('calculatedAt', $data);
        self::assertCount(3, $data['items']);
        self::assertSame(1616, $data['items'][0]['amount']);
        self::assertSame('Протеин −10%', $data['items'][0]['promotion']['name']);
        self::assertNull($data['items'][2]['promotion']);
        self::assertSame(4260, $data['subtotal']);
        self::assertSame(771, $data['discountTotal']);
        self::assertSame(3489, $data['goodsTotal']);
        self::assertSame(184, $data['promoCode']['discount']);
        self::assertNull($data['gift']);
        self::assertSame(['method' => 'courier', 'price' => 300, 'free' => false], $data['delivery']);
        self::assertSame(3789, $data['total']);
        self::assertSame(['le-1', 'le-2'], array_column($data['payments'], 'legalEntityId'));
        self::assertSame([2905, 884], array_column($data['payments'], 'amount'));
    }

    public function testMergesDuplicateProductIdsOverHttp(): void
    {
        $response = $this->request('POST', '/api/cart/calculate', [
            'customer' => ['registered' => true],
            'delivery' => ['method' => 'pickup'],
            'items' => [
                ['productId' => 'p-shaker-600', 'quantity' => 1],
                ['productId' => 'p-shaker-600', 'quantity' => 1],
            ],
        ]);

        self::assertSame(200, $response['status']);

        $data = $this->decode($response['body']);

        self::assertCount(1, $data['items']);
        self::assertSame(2, $data['items'][0]['quantity']);
        self::assertSame(980, $data['items'][0]['baseAmount']);
        self::assertSame(49, $data['items'][0]['buyerDiscount']);
        self::assertSame(931, $data['items'][0]['amount']);
    }

    public function testValidationErrorResponse(): void
    {
        $response = $this->request('POST', '/api/cart/calculate', [
            'delivery' => ['method' => 'pickup'],
            'items' => [
                ['productId' => 'p-whey-900', 'quantity' => 0],
            ],
        ]);

        self::assertSame(422, $response['status']);
        $this->assertJsonContentType($response['headers']);

        $data = $this->decode($response['body']);

        self::assertSame('validation_failed', $data['error']['code']);
        self::assertNotSame([], $data['error']['details']);
        self::assertArrayHasKey('items[0].quantity', $data['error']['details']);
    }

    public function testStrictTypesAreRejected(): void
    {
        $response = $this->request('POST', '/api/cart/calculate', [
            'customer' => ['registered' => 1],
            'delivery' => ['method' => 'Pickup'],
            'items' => [
                ['productId' => 'p-whey-900', 'quantity' => 1],
            ],
        ]);

        self::assertSame(422, $response['status']);

        $data = $this->decode($response['body']);

        self::assertSame('validation_failed', $data['error']['code']);
        self::assertArrayHasKey('customer.registered', $data['error']['details']);
        self::assertArrayHasKey('delivery.method', $data['error']['details']);
    }

    public function testBadJsonResponse(): void
    {
        $response = $this->rawRequest('POST', '/api/cart/calculate', '{"items":');

        self::assertSame(400, $response['status']);
        $this->assertJsonContentType($response['headers']);

        $data = $this->decode($response['body']);

        self::assertSame('bad_request', $data['error']['code']);
    }

    public function testUnknownProductResponse(): void
    {
        $response = $this->request('POST', '/api/cart/calculate', [
            'delivery' => ['method' => 'pickup'],
            'items' => [
                ['productId' => 'p-missing', 'quantity' => 1],
            ],
        ]);

        self::assertSame(422, $response['status']);

        $data = $this->decode($response['body']);

        self::assertSame('unknown_product', $data['error']['code']);
        self::assertSame(['p-missing'], $data['error']['details']['productIds']);
    }

    public function testPromoCodeErrorResponse(): void
    {
        $response = $this->request('POST', '/api/cart/calculate', [
            'promoCode' => 'NOPE',
            'delivery' => ['method' => 'pickup'],
            'items' => [
                ['productId' => 'p-whey-900', 'quantity' => 1],
            ],
        ]);

        self::assertSame(422, $response['status']);

        $data = $this->decode($response['body']);

        self::assertSame('promo_code_invalid', $data['error']['code']);
        self::assertSame('not_found', $data['error']['details']['reason']);
    }

    public function testNotFoundResponse(): void
    {
        $response = $this->request('GET', '/nope');

        self::assertSame(404, $response['status']);
        $this->assertJsonContentType($response['headers']);

        $data = $this->decode($response['body']);

        self::assertSame('not_found', $data['error']['code']);
        self::assertArrayNotHasKey('details', $data['error']);
    }

    public function testMethodNotAllowedResponse(): void
    {
        $response = $this->request('GET', '/api/cart/calculate');

        self::assertSame(405, $response['status']);
        $this->assertJsonContentType($response['headers']);

        $data = $this->decode($response['body']);

        self::assertSame('method_not_allowed', $data['error']['code']);
    }

    /**
     * @param array<string, mixed>|null $payload
     *
     * @return array{status: int, headers: list<string>, body: string}
     */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        $options = [
            'method' => $method,
            'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
            'ignore_errors' => true,
            'timeout' => 10,
        ];

        if ($payload !== null) {
            $options['content'] = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }

        $body = file_get_contents(
            sprintf('http://127.0.0.1:%d%s', self::$port, $path),
            false,
            stream_context_create(['http' => $options]),
        );

        $headers = $http_response_header ?? [];

        self::assertNotFalse($body, 'HTTP request failed');
        self::assertNotSame([], $headers, 'No HTTP response headers');
        self::assertSame(1, preg_match('#^HTTP/\S+\s+(\d{3})#', $headers[0], $matches), 'Cannot parse status line');

        return [
            'status' => (int) $matches[1],
            'headers' => $headers,
            'body' => $body,
        ];
    }

    /**
     * @return array{status: int, headers: list<string>, body: string}
     */
    private function rawRequest(string $method, string $path, string $content): array
    {
        $options = [
            'method' => $method,
            'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
            'content' => $content,
            'ignore_errors' => true,
            'timeout' => 10,
        ];

        $body = file_get_contents(
            sprintf('http://127.0.0.1:%d%s', self::$port, $path),
            false,
            stream_context_create(['http' => $options]),
        );

        $headers = $http_response_header ?? [];

        self::assertNotFalse($body, 'HTTP request failed');
        self::assertNotSame([], $headers, 'No HTTP response headers');
        self::assertSame(1, preg_match('#^HTTP/\S+\s+(\d{3})#', $headers[0], $matches), 'Cannot parse status line');

        return [
            'status' => (int) $matches[1],
            'headers' => $headers,
            'body' => $body,
        ];
    }

    /**
     * @param list<string> $headers
     */
    private function assertJsonContentType(array $headers): void
    {
        $contentType = '';

        foreach ($headers as $header) {
            if (stripos($header, 'Content-Type:') === 0) {
                $contentType = $header;
            }
        }

        self::assertStringContainsString('application/json', strtolower($contentType));
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $body): array
    {
        $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
        if ($socket === false) {
            self::fail(sprintf('Cannot allocate a port: %s', $errorMessage));
        }

        $name = stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr(strrchr((string) $name, ':'), 1);
    }

    private static function waitUntilReady(): void
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $connection = @fsockopen('127.0.0.1', self::$port, $errorCode, $errorMessage, 0.05);
            if (is_resource($connection)) {
                fclose($connection);

                return;
            }

            usleep(50_000);
        }

        self::fail('The built-in PHP server did not start');
    }
}
