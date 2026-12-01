<?php

declare(strict_types=1);

use App\Cron\Command\PartitionsRotateCommand;
use App\Admin\Repository\SettingsRepository;
use App\Shared\Db\Connection;
use App\Shared\Db\Partitions;
use Symfony\Component\Console\Tester\CommandTester;

beforeEach(function (): void {
    $this->pdo = pdo();
    $rows = $this->pdo->query(
        "SELECT i.inhrelid::regclass::text AS n FROM pg_inherits i WHERE i.inhparent='stats.rrweb_chunks'::regclass"
    )->fetchAll(PDO::FETCH_COLUMN);
    foreach ($rows as $r) { $this->pdo->exec("DROP TABLE IF EXISTS {$r}"); }
});

test('partitions:rotate creates an rrweb_chunks partition for today', function (): void {
    $db = new Connection($this->pdo);
    $cmd = new PartitionsRotateCommand(new Partitions($this->pdo), new SettingsRepository($db), $db);
    (new CommandTester($cmd))->execute([]);

    $today = (new DateTimeImmutable('today'))->format('Y_m_d');
    $exists = (bool)$this->pdo->query(
        "SELECT 1 FROM pg_class WHERE relname = 'rrweb_chunks_{$today}'"
    )->fetchColumn();
    expect($exists)->toBeTrue();
});

test('partitions:rotate removes expired postback requests while retaining new history', function (): void {
    $db = new Connection($this->pdo);
    $db->execute('DELETE FROM core.postback_requests');
    $log = new \App\Shared\Postback\RequestLog($db);
    $request = (new \Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', '/postback');
    $old = $log->begin($request, '', 0, hash('sha256', ''));
    $new = $log->begin($request, '', 0, hash('sha256', ''));
    $db->execute("UPDATE core.postback_requests SET received_at = now() - interval '31 days' WHERE id = :id", ['id' => $old]);
    $cmd = new PartitionsRotateCommand(new Partitions($this->pdo), new SettingsRepository($db), $db);
    (new CommandTester($cmd))->execute([]);
    expect($db->fetchScalar('SELECT id FROM core.postback_requests'))->toBe($new);
});
