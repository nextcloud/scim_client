<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ScimClient\Tests\Unit\Service;

use OCA\ScimClient\AuditLog\Operation;
use OCA\ScimClient\Db\ScimServer;
use OCA\ScimClient\Db\ScimServerMapper;
use OCA\ScimClient\Service\ScimServerService;
use OCP\DB\Exception;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use OCP\Security\ICrypto;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class ScimServerServiceTest extends TestCase {
	private ScimServerMapper&MockObject $mapper;
	private IEventDispatcher&MockObject $eventDispatcher;
	private ScimServerService $service;
	/** @var list<CriticalActionPerformedEvent> */
	private array $events = [];

	protected function setUp(): void {
		$this->mapper = $this->createMock(ScimServerMapper::class);
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('encrypt')->willReturn('encrypted');
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);
		$this->eventDispatcher->method('dispatchTyped')->willReturnCallback(function (CriticalActionPerformedEvent $event): void {
			$this->events[] = $event;
		});
		$this->service = new ScimServerService($this->createMock(LoggerInterface::class), $this->mapper, $crypto, $this->eventDispatcher);
	}

	public function testRegisterLogsServerWithoutApiKey(): void {
		$this->mapper->method('insert')->willReturnCallback(static function (ScimServer $server): ScimServer {
			$server->setId(7);
			return $server;
		});

		$this->service->registerScimServer(['name' => ' idp ', 'url' => 'https://idp.example.com/', 'api_key' => 'secret']);

		$this->assertCount(1, $this->events);
		$this->assertSame('SCIM server %s was registered with name %s and URL %s', $this->events[0]->getLogMessage());
		$this->assertSame(['serverId' => 7, 'name' => 'idp', 'url' => 'https://idp.example.com'], $this->events[0]->getParameters());
		$this->assertOperation(Operation::ServerCreated, $this->events[0]);
	}

	public function testRegisterFailureLogsNothing(): void {
		$this->mapper->method('insert')->willThrowException(new Exception('fail'));

		$this->assertNull($this->service->registerScimServer(['name' => 'idp', 'url' => 'https://idp.example.com', 'api_key' => '']));
		$this->assertSame([], $this->events);
	}

	public function testUpdateLogsServerWithoutApiKey(): void {
		$this->mapper->method('update')->willReturnArgument(0);

		$this->service->updateScimServer(new ScimServer(['id' => 7, 'name' => 'idp', 'url' => 'https://idp.example.com', 'api_key' => 'secret']));

		$this->assertCount(1, $this->events);
		$this->assertSame('SCIM server %s was updated with name %s and URL %s', $this->events[0]->getLogMessage());
		$this->assertSame(['serverId' => 7, 'name' => 'idp', 'url' => 'https://idp.example.com'], $this->events[0]->getParameters());
		$this->assertOperation(Operation::ServerUpdated, $this->events[0]);
	}

	public function testUnregisterLogsServer(): void {
		$this->mapper->method('delete')->willReturnArgument(0);

		$this->service->unregisterScimServer(new ScimServer(['id' => 7, 'name' => 'idp', 'url' => 'https://idp.example.com']));

		$this->assertCount(1, $this->events);
		$this->assertSame('SCIM server %s with name %s was unregistered', $this->events[0]->getLogMessage());
		$this->assertSame(['serverId' => 7, 'name' => 'idp'], $this->events[0]->getParameters());
		$this->assertOperation(Operation::ServerDeleted, $this->events[0]);
	}

	public function testUnregisterFailureLogsNothing(): void {
		$this->mapper->method('delete')->willThrowException(new Exception('fail'));

		$this->assertNull($this->service->unregisterScimServer(new ScimServer(['id' => 7, 'name' => 'idp'])));
		$this->assertSame([], $this->events);
	}

	private function assertOperation(Operation $operation, CriticalActionPerformedEvent $event): void {
		if (method_exists($event, 'getOperation')) {
			$this->assertSame($operation->value, $event->getOperation());
		}
	}
}
