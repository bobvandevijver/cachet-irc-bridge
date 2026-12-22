<?php

namespace App\Parser;

use App\DbConnector;
use App\IrcConnector;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

abstract class AbstractSharedParser
{
  public function __construct(
      protected SymfonyStyle $console,
      protected DbConnector $db,
      protected IrcConnector $irc,
      protected HttpClientInterface $httpClient)
  {
  }

  /**
   * @throws ClientExceptionInterface
   * @throws DecodingExceptionInterface
   * @throws RedirectionExceptionInterface
   * @throws ServerExceptionInterface
   * @throws TransportExceptionInterface
   */
  public function __invoke(): int
  {
    $endpoint = $_ENV['FRONTEND_HOST'] . $this->getEndpoint();
    $page     = 1;

    // By default only the first (most recent) page is fetched; parsers that
    // need all resources can enable pagination.
    do {
      $response = $this->httpClient->request('GET', $endpoint,
          $this->isPaginated() ? ['query' => ['page' => $page]] : []);
      if ($response->getStatusCode() !== 200) {
        $this->console->error([
            'HTTP request failed for:',
            $endpoint,
            'The error message was:',
            json_encode($response->getInfo()),
        ]);

        return Command::FAILURE;
      }

      $body     = $response->toArray();
      $included = $this->indexIncluded($body['included'] ?? []);

      foreach ($body['data'] ?? [] as $resource) {
        $this->parseObject($resource, $included);
      }

      ++$page;
    } while ($this->isPaginated() && !empty($body['links']['next']));

    return Command::SUCCESS;
  }

  /**
   * Whether all pages of results should be fetched, instead of only the
   * first (most recent) page.
   */
  protected function isPaginated(): bool
  {
    return false;
  }

  /**
   * Index JSON:API included resources by "<type>:<id>" for easy lookups.
   */
  protected function indexIncluded(array $included): array
  {
    $index = [];
    foreach ($included as $resource) {
      $index[$resource['type'] . ':' . $resource['id']] = $resource;
    }

    return $index;
  }

  protected abstract function getEndpoint(): string;

  /**
   * @param array $resource A JSON:API resource object
   * @param array $included Related JSON:API resources, indexed by "<type>:<id>"
   */
  protected abstract function parseObject(array $resource, array $included): void;
}