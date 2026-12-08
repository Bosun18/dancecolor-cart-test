<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\TestCase;
use yii\web\Application;
use yii\web\Request;
use yii\web\Response;

final class CartControllerTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;

    private static int $port = 0;

    public static function setUpBeforeClass(): void
    {
        [self::$server, self::$port] = self::startServer();
    }

    public static function tearDownAfterClass(): void
    {
        self::stopServer(self::$server);
        self::$server = null;
    }

    public function testCalculatesCartOverHttp(): void
    {
        $response = $this->request('POST', '/api/cart/calculate', $this->demoPayload());

        self::assertSame(200, $response['status']);
        $this->assertJsonContentType($response['headers']);

        $this->assertFullCalculation($this->decode($response['body']));
    }

    public function testFullResponseThroughYiiApplication(): void
    {
        $config = require dirname(__DIR__, 2) . '/config/web.php';
        $app = new Application($config);

        $request = new Request();
        $request->setUrl('/api/cart/calculate');
        $request->setPathInfo('api/cart/calculate');
        $request->setBodyParams($this->demoPayload());
        $app->set('request', $request);

        $previousMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $_SERVER['REQUEST_METHOD'] = 'POST';

        try {
            $response = $app->handleRequest($request);
        } finally {
            if ($previousMethod === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $previousMethod;
            }
        }

        self::assertSame(200, $response->statusCode);
        self::assertSame(Response::FORMAT_JSON, $response->format);

        $data = $response->data;
        self::assertIsArray($data);

        $this->assertFullCalculation($data);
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

    public function testEmptyCartResponse(): void
    {
        $response = $this->request('POST', '/api/cart/calculate', [
            'delivery' => ['method' => 'pickup'],
            'items' => [],
        ]);

        self::assertSame(422, $response['status']);

        $data = $this->decode($response['body']);

        self::assertSame('validation_failed', $data['error']['code']);
        self::assertNotSame([], $data['error']['details']);
        self::assertArrayHasKey('items', $data['error']['details']);
    }

    /**
     * @dataProvider invalidQuantities
     */
    public function testQuantityValidation(string $rawBody): void
    {
        $response = $this->rawRequest('POST', '/api/cart/calculate', $rawBody);

        self::assertSame(422, $response['status']);
        $this->assertJsonContentType($response['headers']);

        $data = $this->decode($response['body']);

        self::assertSame('validation_failed', $data['error']['code']);
        self::assertArrayHasKey('items[0].quantity', $data['error']['details']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidQuantities(): array
    {
        $template = '{"delivery":{"method":"pickup"},"items":[{"productId":"p-whey-900","quantity":%s}]}';

        return [
            'zero' => [sprintf($template, '0')],
            'negative' => [sprintf($template, '-1')],
            'float' => [sprintf($template, '1.0')],
            'string' => [sprintf($template, '"2"')],
        ];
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

    /**
     * @dataProvider nonObjectJsonBodies
     */
    public function testNonObjectJsonIsRejected(string $rawBody): void
    {
        $response = $this->rawRequest('POST', '/api/cart/calculate', $rawBody);

        self::assertSame(400, $response['status']);
        $this->assertJsonContentType($response['headers']);

        $data = $this->decode($response['body']);

        self::assertSame('bad_request', $data['error']['code']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonObjectJsonBodies(): array
    {
        return [
            'null' => ['null'],
            'array' => ['[]'],
            'string' => ['"foo"'],
            'boolean' => ['true'],
        ];
    }

    public function testEmptyObjectFailsValidation(): void
    {
        $response = $this->rawRequest('POST', '/api/cart/calculate', '{}');

        self::assertSame(422, $response['status']);
        $this->assertJsonContentType($response['headers']);

        $data = $this->decode($response['body']);

        self::assertSame('validation_failed', $data['error']['code']);
        self::assertNotSame([], $data['error']['details']);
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

    public function testBrokenConfigurationReturns500(): void
    {
        $dataPath = sys_get_temp_dir() . '/dancecolor-broken-' . bin2hex(random_bytes(4));
        self::assertTrue(mkdir($dataPath));
        $root = dirname(__DIR__, 2);
        copy($root . '/data/rules.json', $dataPath . '/rules.json');
        copy($root . '/data/promo-codes.json', $dataPath . '/promo-codes.json');
        file_put_contents($dataPath . '/catalog.json', '{"categories": [');

        $environment = getenv();
        if (!is_array($environment)) {
            $environment = [];
        }

        [$server, $port] = self::startServer(array_merge($environment, ['DATA_PATH' => $dataPath]));

        try {
            $response = $this->request('POST', '/api/cart/calculate', [
                'delivery' => ['method' => 'pickup'],
                'items' => [['productId' => 'p-whey-900', 'quantity' => 1]],
            ], $port);

            self::assertSame(500, $response['status']);
            $this->assertJsonContentType($response['headers']);

            $data = $this->decode($response['body']);

            self::assertSame('internal_error', $data['error']['code']);
            self::assertArrayNotHasKey('details', $data['error']);
        } finally {
            self::stopServer($server);
            @unlink($dataPath . '/catalog.json');
            @unlink($dataPath . '/rules.json');
            @unlink($dataPath . '/promo-codes.json');
            @rmdir($dataPath);
        }
    }

    public function testBrokenPromoCodeConfigurationReturns500(): void
    {
        $dataPath = sys_get_temp_dir() . '/dancecolor-bad-promo-' . bin2hex(random_bytes(4));
        self::assertTrue(mkdir($dataPath));
        $root = dirname(__DIR__, 2);
        copy($root . '/data/rules.json', $dataPath . '/rules.json');
        copy($root . '/data/catalog.json', $dataPath . '/catalog.json');
        file_put_contents($dataPath . '/promo-codes.json', '{"promo_codes": [');

        $environment = getenv();
        if (!is_array($environment)) {
            $environment = [];
        }

        [$server, $port] = self::startServer(array_merge($environment, ['DATA_PATH' => $dataPath]));

        try {
            $response = $this->request('POST', '/api/cart/calculate', [
                'delivery' => ['method' => 'pickup'],
                'items' => [['productId' => 'p-whey-900', 'quantity' => 1]],
            ], $port);

            self::assertSame(500, $response['status']);
            $this->assertJsonContentType($response['headers']);

            $data = $this->decode($response['body']);

            self::assertSame('internal_error', $data['error']['code']);
            self::assertArrayNotHasKey('details', $data['error']);
        } finally {
            self::stopServer($server);
            @unlink($dataPath . '/catalog.json');
            @unlink($dataPath . '/rules.json');
            @unlink($dataPath . '/promo-codes.json');
            @rmdir($dataPath);
        }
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
     * @return array<string, mixed>
     */
    private function demoPayload(): array
    {
        return [
            'customer' => ['registered' => true],
            'promoCode' => ' sport5 ',
            'delivery' => ['method' => 'courier'],
            'items' => [
                ['productId' => 'p-whey-900', 'quantity' => 1],
                ['productId' => 'p-bcaa-300', 'quantity' => 1],
                ['productId' => 'p-shaker-600', 'quantity' => 2],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function assertFullCalculation(array $data): void
    {
        self::assertSame(
            ['currency', 'calculatedAt', 'items', 'subtotal', 'discountTotal', 'goodsTotal', 'promoCode', 'gift', 'delivery', 'total', 'payments'],
            array_keys($data),
        );
        self::assertSame('RUB', $data['currency']);
        self::assertSame(
            1,
            preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+03:00$/', $data['calculatedAt']),
        );

        $data['calculatedAt'] = 'fixed';

        self::assertSame([
            'currency' => 'RUB',
            'calculatedAt' => 'fixed',
            'items' => [
                [
                    'productId' => 'p-whey-900',
                    'name' => 'Whey Protein 900 г',
                    'quantity' => 1,
                    'unitPrice' => 1990,
                    'baseAmount' => 1990,
                    'buyerDiscount' => 100,
                    'promotion' => [
                        'id' => 'promo-protein',
                        'name' => 'Протеин −10%',
                        'categoryId' => 'cat-protein',
                        'percent' => 10,
                        'discount' => 189,
                    ],
                    'promoCodeDiscount' => 85,
                    'amount' => 1616,
                    'legalEntityId' => 'le-1',
                ],
                [
                    'productId' => 'p-bcaa-300',
                    'name' => 'BCAA 300 г',
                    'quantity' => 1,
                    'unitPrice' => 1290,
                    'baseAmount' => 1290,
                    'buyerDiscount' => 65,
                    'promotion' => [
                        'id' => 'promo-bcaa',
                        'name' => 'BCAA −15%',
                        'categoryId' => 'cat-bcaa',
                        'percent' => 15,
                        'discount' => 184,
                    ],
                    'promoCodeDiscount' => 52,
                    'amount' => 989,
                    'legalEntityId' => 'le-1',
                ],
                [
                    'productId' => 'p-shaker-600',
                    'name' => 'Шейкер 600 мл',
                    'quantity' => 2,
                    'unitPrice' => 490,
                    'baseAmount' => 980,
                    'buyerDiscount' => 49,
                    'promotion' => null,
                    'promoCodeDiscount' => 47,
                    'amount' => 884,
                    'legalEntityId' => 'le-2',
                ],
            ],
            'subtotal' => 4260,
            'discountTotal' => 771,
            'goodsTotal' => 3489,
            'promoCode' => [
                'code' => 'SPORT5',
                'percent' => 5,
                'discount' => 184,
            ],
            'gift' => null,
            'delivery' => [
                'method' => 'courier',
                'price' => 300,
                'free' => false,
            ],
            'total' => 3789,
            'payments' => [
                [
                    'legalEntityId' => 'le-1',
                    'legalEntityName' => 'ООО «ДансКолор Спорт»',
                    'amount' => 2905,
                ],
                [
                    'legalEntityId' => 'le-2',
                    'legalEntityName' => 'ИП Смирнов А. В.',
                    'amount' => 884,
                ],
            ],
        ], $data);
    }

    /**
     * @param array<string, mixed>|null $payload
     *
     * @return array{status: int, headers: list<string>, body: string}
     */
    private function request(string $method, string $path, ?array $payload = null, int $port = 0): array
    {
        $content = $payload === null
            ? ''
            : json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        return $this->httpRequest($method, $path, $content, $port);
    }

    /**
     * @return array{status: int, headers: list<string>, body: string}
     */
    private function rawRequest(string $method, string $path, string $content, int $port = 0): array
    {
        return $this->httpRequest($method, $path, $content, $port);
    }

    /**
     * @return array{status: int, headers: list<string>, body: string}
     */
    private function httpRequest(string $method, string $path, string $content, int $port = 0): array
    {
        $options = [
            'method' => $method,
            'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
            'ignore_errors' => true,
            'timeout' => 10,
        ];

        if ($content !== '') {
            $options['content'] = $content;
        }

        $body = file_get_contents(
            sprintf('http://127.0.0.1:%d%s', $port > 0 ? $port : self::$port, $path),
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

    /**
     * @param array<string, string>|null $environment
     *
     * @return array{resource, int}
     */
    private static function startServer(?array $environment = null): array
    {
        $port = self::freePort();
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', '/dev/null', 'w'],
            2 => ['file', '/dev/null', 'w'],
        ];
        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, '-S', sprintf('127.0.0.1:%d', $port), '-t', 'web', 'web/index.php'],
            $descriptors,
            $pipes,
            dirname(__DIR__, 2),
            $environment,
        );

        if (!is_resource($process)) {
            self::fail('Cannot start the built-in PHP server');
        }

        if (isset($pipes[0])) {
            fclose($pipes[0]);
        }

        self::waitUntilReady($port);

        return [$process, $port];
    }

    /**
     * @param resource $server
     */
    private static function stopServer($server): void
    {
        if (is_resource($server)) {
            proc_terminate($server);
            proc_close($server);
        }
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

    private static function waitUntilReady(int $port): void
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $connection = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.05);
            if (is_resource($connection)) {
                fclose($connection);

                return;
            }

            usleep(50_000);
        }

        self::fail('The built-in PHP server did not start');
    }
}
