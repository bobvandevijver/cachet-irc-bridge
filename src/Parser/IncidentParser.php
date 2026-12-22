<?php

namespace App\Parser;

use App\Model\Incident;

class IncidentParser extends AbstractSharedParser
{
  protected function getEndpoint(): string
  {
    return $_ENV['API_STATUS_ENDPOINT'];
  }

  protected function parseObject(array $resource, array $included): void
  {
    $attributes   = $resource['attributes'];
    $apiIncident  = new Incident([
        'id'                  => $attributes['id'],
        'name'                => $attributes['name'],
        'latest_status'       => $attributes['status']['value'],
        'latest_human_status' => $attributes['status']['human'],
        'permalink'           => rtrim($_ENV['FRONTEND_HOST'], '/') . '/incidents/' . $attributes['guid'],
        'created_at'          => $attributes['created']['string'] ?? NULL,
        'updated_at'          => $attributes['updated']['string'] ?? NULL,
        'updates'             => $this->getUpdates($attributes['id'], $included),
    ]);
    $dbIncident   = $this->db->getIncident($apiIncident->getId());

    if (!$dbIncident) {
      $this->console->text(sprintf('New incident! [%s] %s',
          $apiIncident->getLatestHumanStatus(), $apiIncident->getName()));
      $this->irc->newIncident($apiIncident);

      $this->db->storeIncident($apiIncident);
    } else {
      /** @noinspection PhpNonStrictObjectEqualityInspection */
      if ($dbIncident->getUpdatedAt() == $apiIncident->getUpdatedAt()) {
        // No updates
        return;
      }

      $this->console->text(sprintf('Updated incident! [%s] %s',
          $apiIncident->getLatestHumanStatus(), $apiIncident->getName()));
      $this->irc->updateIncident($apiIncident);

      $this->db->updateIncident($apiIncident);
    }
  }

  /**
   * Collect the incident updates from the "included" resources.
   * The incident endpoint should be requested with "?include=updates".
   *
   * @return array[]
   */
  private function getUpdates(int $incidentId, array $included): array
  {
    $updates = [];
    foreach ($included as $resource) {
      if (($resource['type'] ?? NULL) !== 'updates') {
        continue;
      }

      $attributes = $resource['attributes'];
      if (($attributes['updateable_id'] ?? NULL) != $incidentId) {
        continue;
      }

      $updates[] = [
          'id'         => $attributes['id'],
          'message'    => $attributes['message'],
          'created_at' => $attributes['created']['string'] ?? NULL,
          'updated_at' => $attributes['updated']['string'] ?? NULL,
      ];
    }

    return $updates;
  }
}