<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ScimClient\Tests\Unit\Controller;

use OCA\ScimClient\AuditLog\Operation;
use OCA\ScimClient\Controller\ScimServerController;
use OCA\ScimClient\Db\ScimSyncRequest;
use OCA\ScimClient\Service\ScimApiService;
use OCA\ScimClient\Service\ScimEventService;
use OCA\ScimClient\Service\ScimServerService;
use OCA\ScimClient\Service\ScimSyncRequestService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IRequest;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ScimServerControllerTest extends TestCase {
	private ScimSyncRequestService&MockObject $syncRequestService;
	private IEventDispatcher&MockObject $eventDispatcher;
	private ScimServerController $controller;

	protected function setUp(): void {
		$this->syncRequestService = $this->createMock(ScimSyncRequestService::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);
		$this->controller = new ScimServerController(
			$this->createMock(IRequest::class),
			$this->createMock(ScimApiService::class),
			$this->createMock(ScimEventService::class),
			$this->createMock(ScimServerService::class),
			$this->syncRequestService,
			$this->eventDispatcher,
		);
	}

	public function testSyncRequestIsLogged(): void {
		$this->syncRequestService->method('addScimSyncRequest')->willReturn(new ScimSyncRequest());
		$this->eventDispatcher->expects($this->once())->method('dispatchTyped')->willReturnCallback(function ($event): void {
			$this->assertSame('Sync of all users and groups to SCIM server %s was requested', $event->getLogMessage());
			$this->assertSame(['serverId' => 7], $event->getParameters());
			$this->assertOperation(Operation::ServerSyncRequested, $event);
		});

		$this->controller->syncScimServer(7);
	}

	public function testFailedSyncRequestIsNotLogged(): void {
		$this->syncRequestService->method('addScimSyncRequest')->willReturn(null);
		$this->eventDispatcher->expects($this->never())->method('dispatchTyped');

		$this->controller->syncScimServer(7);
	}

	private function assertOperation(Operation $operation, CriticalActionPerformedEvent $event): void {
		if (method_exists($event, 'getOperation')) {
			$this->assertSame($operation->value, $event->getOperation());
		}
	}
}
