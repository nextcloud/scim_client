<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ScimClient\Tests\Unit\AuditLog;

use OCA\ScimClient\AuditLog\Operation;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use PHPUnit\Framework\TestCase;

final class OperationTest extends TestCase {
	public function testOperationIdsMatchFormat(): void {
		foreach (Operation::cases() as $operation) {
			$this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', $operation->value);
			$this->assertStringStartsWith('scim_client.', $operation->value);
		}
	}

	public function testEventCarriesMessageAndParameters(): void {
		$event = Operation::ServerCreated->event('SCIM server %s was registered with name %s and URL %s', [
			'serverId' => 3,
			'name' => 'idp',
			'url' => 'https://idp.example.com',
		]);

		$this->assertSame('SCIM server %s was registered with name %s and URL %s', $event->getLogMessage());
		$this->assertSame(['serverId' => 3, 'name' => 'idp', 'url' => 'https://idp.example.com'], $event->getParameters());
		$this->assertFalse($event->getObfuscateParameters());
		$this->assertOperation(Operation::ServerCreated, $event);
	}

	public function testNullParameterBecomesEmptyString(): void {
		$event = Operation::ServerSynced->event('Server %s', ['serverId' => null]);

		$this->assertSame(['serverId' => ''], $event->getParameters());
	}

	private function assertOperation(Operation $operation, CriticalActionPerformedEvent $event): void {
		if (method_exists($event, 'getOperation')) {
			$this->assertSame($operation->value, $event->getOperation());
		}
	}
}
