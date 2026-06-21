<?php
require_once __DIR__ . '/../include/mikhmon_compat.php';

class RepairFakeApi
{
  public $commands = array();
  private $responses;

  public function __construct($responses)
  {
    $this->responses = $responses;
  }

  public function comm($path, $params = array())
  {
    $this->commands[] = array($path, $params);
    return isset($this->responses[$path]) ? $this->responses[$path] : array();
  }
}

$api = new RepairFakeApi(array(
  '/system/clock/print' => array(array('date' => '2026-06-21', 'time' => '08:00:00', 'time-zone-name' => 'UTC')),
  '/ip/hotspot/user/profile/print' => array(
    array('name' => '1H-REMOVE', 'on-login' => ',rem,500,1h,500,,Disable,'),
    array('name' => '1H-NOTICE', 'on-login' => ',ntf,500,1h,500,,Disable,'),
    array('name' => 'NO-EXPIRY', 'on-login' => ',0,0,,,Disable,'),
  ),
  '/ip/hotspot/user/print' => array(
    array('.id' => '*1', 'name' => 'active-ok', 'profile' => '1H-REMOVE', 'uptime' => '30m', 'comment' => 'vc-batch'),
    array('.id' => '*2', 'name' => 'overdue-remove', 'profile' => '1H-REMOVE', 'uptime' => '1h5m', 'comment' => 'vc-batch'),
    array('.id' => '*3', 'name' => 'overdue-notice', 'profile' => '1H-NOTICE', 'uptime' => '1h1m', 'comment' => 'vc-batch'),
    array('.id' => '*4', 'name' => 'unused-stock', 'profile' => '1H-REMOVE', 'uptime' => '0s', 'comment' => 'vc-batch'),
    array('.id' => '*5', 'name' => 'no-expiry', 'profile' => 'NO-EXPIRY', 'uptime' => '10m', 'comment' => 'vc-batch'),
  ),
  '/ip/hotspot/active/print' => array(
    array('user' => 'active-ok', 'uptime' => '30m'),
  ),
));

$result = mikhmon_repair_hotspot_ticket_expirations($api, 'UTC');

if ($result['repaired'] !== 1 || $result['expired'] !== 2 || $result['skipped'] !== 2) {
  fwrite(STDERR, 'unexpected repair counters: ' . json_encode($result) . PHP_EOL);
  exit(1);
}

$setComment = false;
$addScheduler = false;
$removedOverdue = false;
$limitedNotice = false;
$touchedUnused = false;

foreach ($api->commands as $command) {
  list($path, $params) = $command;
  if ($path === '/ip/hotspot/user/set' && isset($params['.id']) && $params['.id'] === '*1' && isset($params['comment']) && strpos($params['comment'], '2026-06-21 08:30:00') === 0) {
    $setComment = true;
  }
  if ($path === '/system/scheduler/add' && isset($params['name']) && $params['name'] === 'mikhmon-expire-active-ok' && $params['start-date'] === '2026-06-21' && $params['start-time'] === '08:30:00') {
    $addScheduler = true;
  }
  if ($path === '/ip/hotspot/user/remove' && isset($params['.id']) && $params['.id'] === '*2') {
    $removedOverdue = true;
  }
  if ($path === '/ip/hotspot/user/set' && isset($params['.id']) && $params['.id'] === '*3' && isset($params['limit-uptime']) && $params['limit-uptime'] === '1s') {
    $limitedNotice = true;
  }
  if (isset($params['.id']) && $params['.id'] === '*4') {
    $touchedUnused = true;
  }
}

if (!$setComment || !$addScheduler || !$removedOverdue || !$limitedNotice) {
  fwrite(STDERR, 'repair did not issue expected RouterOS commands' . PHP_EOL);
  exit(1);
}

if ($touchedUnused) {
  fwrite(STDERR, 'unused stock tickets must not be given an expiration before first use' . PHP_EOL);
  exit(1);
}

echo "mikhmon_ticket_repair_test passed\n";
