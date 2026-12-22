<?php

namespace App\Parser;

use App\Model\Component;

class ComponentParser extends AbstractSharedParser
{
  protected function getEndpoint(): string
  {
    return $_ENV['API_COMPONENT_ENDPOINT'];
  }

  /**
   * All components are of interest, so all pages are fetched.
   */
  protected function isPaginated(): bool
  {
    return true;
  }

  protected function parseObject(array $resource, array $included): void
  {
    $attributes    = $resource['attributes'];
    $groupData     = $resource['relationships']['group']['data'] ?? NULL;
    $apiComponent  = new Component([
        'id'          => $attributes['id'],
        'name'        => $attributes['name'],
        // Incidents and maintenance affect the latest (effective) status of a
        // component, which can differ from the baseline status and can change
        // without the baseline updated_at timestamp changing.
        'status'      => $attributes['latest_status']['value'],
        'status_name' => $attributes['latest_status']['human'],
        'link'        => $attributes['link'] ?? NULL,
        'group_id'    => isset($groupData['id']) ? (int) $groupData['id'] : NULL,
        'created_at'  => $attributes['created']['string'] ?? NULL,
        'updated_at'  => $attributes['updated']['string'] ?? NULL,
    ]);
    $dbComponent   = $this->db->getComponent($apiComponent->getId());

    if (!$dbComponent) {
      $this->console->text(sprintf('New component! [%s] %s',
          $apiComponent->getStatusName(), $apiComponent->getName()));
      $this->irc->updateComponent($apiComponent, $this->getComponentGroup($apiComponent, $included));

      $this->db->storeComponent($apiComponent);
    } else {
      // Compare the effective statuses only; an effective status change can
      // occur without the updated_at timestamp changing.
      if ($dbComponent->getStatus() === $apiComponent->getStatus()) {
        // No status change
        return;
      }

      $this->console->text(sprintf('Updated component! [%s] %s',
          $apiComponent->getStatusName(), $apiComponent->getName()));
      $this->irc->updateComponent($apiComponent, $this->getComponentGroup($apiComponent, $included));

      $this->db->updateComponent($apiComponent);
    }
  }

  /**
   * Resolve the component group name from the "included" resources.
   * The component endpoint should be requested with "?include=group".
   */
  private function getComponentGroup(Component $component, array $included): ?string
  {
    if (!$groupId = $component->getGroupId()) {
      return NULL;
    }

    return $included['componentGroups:' . $groupId]['attributes']['name'] ?? NULL;
  }
}