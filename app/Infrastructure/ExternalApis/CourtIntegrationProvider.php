<?php

namespace App\Infrastructure\ExternalApis;

use App\Exceptions\NotFoundException;
use App\Exceptions\ServerException;
use App\Traits\HandlesExceptions;
use GuzzleHttp\Client;

class CourtIntegrationProvider
{
    use HandlesExceptions;
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * @throws NotFoundException
     * @throws ServerException
     */
    private function sendRequest($url, $method, $headers_with_body = [])
    {
        $res = $this->safeCall(fn() => $this->client->request($method, $url, $headers_with_body)->getBody()->getContents());
        return json_decode($res);
    }
}
