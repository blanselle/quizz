<?php

namespace App\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class ApiTestCase extends WebTestCase
{
    protected const string PASSWORD = 'supersecret1234';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $connection = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $connection->executeStatement('TRUNCATE TABLE refresh_tokens, app_user RESTART IDENTITY CASCADE');
    }

    /**
     * @param array<string, mixed>|null $json
     *
     * @return array<string, mixed>
     */
    protected function request(string $method, string $uri, ?array $json = null, ?string $token = null): array
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if (null !== $token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }

        $this->client->request($method, $uri, server: $server, content: null === $json ? null : json_encode($json, \JSON_THROW_ON_ERROR));

        return json_decode($this->client->getResponse()->getContent() ?: '[]', true) ?? [];
    }

    protected function register(string $email = 'user@example.com'): void
    {
        $this->request('POST', '/api/users', ['email' => $email, 'plainPassword' => self::PASSWORD]);
        $this->assertResponseStatusCodeSame(201);
    }

    /**
     * @return array{token: string, refresh_token: string}
     */
    protected function login(string $email = 'user@example.com'): array
    {
        $data = $this->request('POST', '/auth/login', ['email' => $email, 'password' => self::PASSWORD]);
        $this->assertResponseIsSuccessful();

        return $data;
    }
}
