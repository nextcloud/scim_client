<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ScimClient\Service;

use OCA\ScimClient\AuditLog\Operation;
use OCA\ScimClient\Db\ScimServer;
use OCA\ScimClient\Db\ScimServerMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\DB\Exception;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Security\ICrypto;
use Psr\Log\LoggerInterface;

class ScimServerService {

	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ScimServerMapper $mapper,
		private readonly ICrypto $crypto,
		private readonly IEventDispatcher $eventDispatcher,
	) {
	}

	public function registerScimServer(array $params): ?ScimServer {
		$name = trim($params['name']);
		if (!$name) {
			$this->logger->error('Failed to register SCIM server. Name cannot be empty.');
			return null;
		}
		$params['name'] = $name;

		if (!str_starts_with($params['url'], 'http://') && !str_starts_with($params['url'], 'https://')) {
			$this->logger->error('Failed to register SCIM server. URL must start with `http://` or `https://`.');
			return null;
		}

		$params['url'] = rtrim($params['url'], '/');

		if ($params['api_key']) {
			$params['api_key'] = $this->crypto->encrypt($params['api_key']);
		}

		try {
			$server = $this->mapper->insert(new ScimServer($params));
		} catch (Exception $e) {
			$this->logger->error('Failed to register SCIM server. Error: ' . $e->getMessage(), ['exception' => $e]);
			return null;
		}

		$this->eventDispatcher->dispatchTyped(Operation::ServerCreated->event('SCIM server %s was registered with name %s and URL %s', [
			'serverId' => $server->getId(),
			'name' => $server->getName(),
			'url' => $server->getUrl(),
		]));

		return $server;
	}

	public function unregisterScimServer(ScimServer $server): ?ScimServer {
		try {
			$server = $this->mapper->delete($server);
		} catch (Exception $e) {
			$this->logger->error('Failed to unregister SCIM server. Error: ' . $e->getMessage(), ['exception' => $e]);
			return null;
		}

		$this->eventDispatcher->dispatchTyped(Operation::ServerDeleted->event('SCIM server %s with name %s was unregistered', [
			'serverId' => $server->getId(),
			'name' => $server->getName(),
		]));

		return $server;
	}

	public function getRegisteredScimServers(): array {
		try {
			return array_map(function (ScimServer $s): array {
				$server = $s->jsonSerialize();

				if ($server['api_key']) {
					$server['api_key'] = $this->crypto->decrypt($server['api_key']);
				}

				return $server;
			}, $this->mapper->findAll());
		} catch (Exception $e) {
			$this->logger->debug('Failed to get registered SCIM servers. Error: ' . $e->getMessage(), ['exception' => $e]);
			return [];
		}
	}

	public function getScimServer(int $id): ?ScimServer {
		try {
			$server = $this->mapper->findById($id);

			$apiKey = $server->getApiKey();
			if ($apiKey) {
				$server->setApiKey($this->crypto->decrypt($apiKey));
			}

			return $server;
		} catch (DoesNotExistException|MultipleObjectsReturnedException|Exception $e) {
			$this->logger->debug('Failed to get SCIM server. Error: ' . $e->getMessage(), ['exception' => $e]);
			return null;
		}
	}

	public function getScimServerByName(string $name): ?ScimServer {
		try {
			$server = $this->mapper->findByName($name);

			$apiKey = $server->getApiKey();
			if ($apiKey) {
				$server->setApiKey($this->crypto->decrypt($apiKey));
			}

			return $server;
		} catch (DoesNotExistException|MultipleObjectsReturnedException|Exception $e) {
			$this->logger->debug('Failed to get SCIM server by name. Error: ' . $e->getMessage(), ['exception' => $e]);
			return null;
		}
	}

	public function updateScimServer(ScimServer $server): ?ScimServer {
		try {
			$apiKey = $server->getApiKey();
			if ($apiKey) {
				$server->setApiKey($this->crypto->encrypt($apiKey));
			}

			$server = $this->mapper->update($server);
		} catch (Exception $e) {
			$this->logger->error('Failed to update ScimServer. Error: ' . $e->getMessage(), ['exception' => $e]);
			return null;
		}

		$this->eventDispatcher->dispatchTyped(Operation::ServerUpdated->event('SCIM server %s was updated with name %s and URL %s', [
			'serverId' => $server->getId(),
			'name' => $server->getName(),
			'url' => $server->getUrl(),
		]));

		return $server;
	}
}
