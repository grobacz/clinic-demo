<?php

declare(strict_types=1);

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;

final class CorsTest extends ApiTestCase
{
    protected static ?bool $alwaysBootKernel = true;

    public function testGraphqlPreflightReturnsCorsHeaders(): void
    {
        static::createClient()->request('OPTIONS', '/api/graphql', [
            'headers' => [
                'Origin' => 'http://localhost:3000',
                'Access-Control-Request-Method' => 'POST',
                'Access-Control-Request-Headers' => 'content-type',
            ],
        ]);

        self::assertResponseStatusCodeSame(204);
        self::assertResponseHeaderSame('Access-Control-Allow-Origin', 'http://localhost:3000');
        self::assertResponseHeaderSame('Access-Control-Allow-Methods', 'GET, POST, PATCH, DELETE, OPTIONS');
        self::assertResponseHeaderSame('Access-Control-Allow-Headers', 'Authorization, Content-Type');
    }
}
