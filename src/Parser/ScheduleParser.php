<?php

namespace App\Parser;

use App\Model\Schedule;

class ScheduleParser extends AbstractSharedParser
{
  protected function getEndpoint(): string
  {
    return $_ENV['API_SCHEDULE_ENDPOINT'];
  }

  protected function parseObject(array $resource, array $included): void
  {
    $attributes   = $resource['attributes'];
    $apiSchedule  = new Schedule([
        'id'           => $attributes['id'],
        'name'         => $attributes['name'],
        'status'       => $attributes['status']['value'],
        'human_status' => $attributes['status']['human'],
        'created_at'   => $attributes['created']['string'] ?? NULL,
        'updated_at'   => $attributes['updated']['string'] ?? NULL,
    ]);
    $dbSchedule   = $this->db->getSchedule($apiSchedule->getId());

    if (!$dbSchedule) {
      $this->console->text(sprintf('New schedule! [%s] %s',
          $apiSchedule->getHumanStatus(), $apiSchedule->getName()));
      $this->irc->newSchedule($apiSchedule);

      $this->db->storeSchedule($apiSchedule);
    } else {
      // The schedule status is calculated from the current time and the
      // maintenance window, so it can change without updated_at changing.
      if ($dbSchedule->getStatus() === $apiSchedule->getStatus()) {
        // No status change
        return;
      }

      $this->console->text(sprintf('Updated schedule! [%s] %s',
          $apiSchedule->getHumanStatus(), $apiSchedule->getName()));
      $this->irc->updateSchedule($apiSchedule);

      $this->db->updateSchedule($apiSchedule);
    }
  }
}