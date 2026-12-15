<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ScimClient\Tests\Unit\Service;

use OCA\ScimClient\AuditLog\Operation;
use OCA\ScimClient\Service\NetworkService;
use OCA\ScimClient\Service\ScimApiService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use TheIconic\NameParser\Parser;

final class ScimApiServiceTest extends TestCase {
	public function testSyncLogsServerAndResultCounts(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$user->method('getDisplayName')->willReturn('Alice');
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('search')->willReturn([$user]);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('search')->willReturn([]);
		$networkService = $this->createMock(NetworkService::class);
		$networkService->method('request')->willReturnCallback(static fn (array $server, string $endpoint, array $params, string $method): array => match ($endpoint . ' ' . $method) {
			'/ServiceProviderConfig GET' => ['bulk' => ['supported' => false]],
			'/Users POST' => ['id' => 'remote-alice', 'schemas' => ['urn:ietf:params:scim:schemas:core:2.0:User']],
			default => ['Resources' => []],
		});
		$eventDispatcher = $this->createMock(IEventDispatcher::class);
		$eventDispatcher->expects($this->once())->method('dispatchTyped')->willReturnCallback(function ($event): void {
			$this->assertSame('Users and groups were synced to SCIM server %s: %d operations succeeded, %d failed', $event->getLogMessage());
			$this->assertSame(['serverId' => 7, 'succeeded' => 1, 'failed' => 0], $event->getParameters());
			$this->assertOperation(Operation::ServerSynced, $event);
		});
		$service = new ScimApiService($groupManager, $userManager, $networkService, $this->createMock(LoggerInterface::class), new Parser(), $eventDispatcher);

		$service->syncScimServer(['id' => 7, 'name' => 'idp', 'url' => 'https://idp.example.com', 'api_key' => 'secret']);
	}

	private function assertOperation(Operation $operation, CriticalActionPerformedEvent $event): void {
		if (method_exists($event, 'getOperation')) {
			$this->assertSame($operation->value, $event->getOperation());
		}
	}
}
