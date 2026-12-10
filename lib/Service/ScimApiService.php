<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\ScimClient\Service;

use OCA\ScimClient\AppInfo\Application;
use OCA\ScimClient\AuditLog\Operation;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\PreConditionNotMetException;
use Psr\Log\LoggerInterface;
use TheIconic\NameParser\Parser;

/**
 * Service to make requests to SCIM server
 */
class ScimApiService {

	private const ALLOWED_USER_ATTRIBUTES = [
		'active' => 'active',
		'displayName' => 'name',
		'eMailAddress' => 'emails',
	];

	public function __construct(
		private readonly IGroupManager $groupManager,
		private readonly IUserManager $userManager,
		private readonly NetworkService $networkService,
		private readonly LoggerInterface $logger,
		private readonly Parser $nameParser,
		private readonly IEventDispatcher $eventDispatcher,
	) {
	}

	/**
	 * @param array $server
	 * @return array
	 * @throws PreConditionNotMetException
	 */
	public function getScimServerConfig(array $server): array {
		return (array)$this->networkService->request($server, '/ServiceProviderConfig', [], 'GET');
	}

	/**
	 * @param array $server
	 * @param array $operations
	 * @param int $maxOperations
	 * @return array
	 * @throws PreConditionNotMetException
	 */
	public function sendBulkRequest(array $server, array &$operations, int $maxOperations): array {
		$responses = [];

		while ($operations) {
			$params = [
				'schemas' => [Application::SCIM_API_SCHEMA . ':BulkRequest'],
				'Operations' => array_splice($operations, 0, $maxOperations),
			];

			$response = $this->networkService->request($server, '/Bulk', $params, 'POST');
			$success = in_array(Application::SCIM_API_SCHEMA . ':BulkResponse', $response['schemas'] ?? []);
			$this->logger->{ $success ? 'debug' : 'error' }('SCIM /Bulk POST', ['responseBody' => $response]);
			$responses = array_merge($responses, $response['Operations'] ?? []);
		}

		return $responses;
	}

	/**
	 * @param array $server
	 * @param string $userId
	 * @return string
	 * @throws PreConditionNotMetException
	 */
	public function getScimServerUID(array $server, string $userId): string {
		$params = [
			'filter' => sprintf('externalId eq "%s" or userName eq "%s"', $userId, $userId),
		];
		$results = $this->networkService->request($server, '/Users', $params, 'GET');
		$success = $results && empty($results['error']);
		$this->logger->{ $success ? 'debug' : 'error' }('SCIM /Users GET', ['responseBody' => $results]);

		if (!$success) {
			return '';
		}

		$user = array_shift($results['Resources']);
		return $user['id'] ?? '';
	}

	/**
	 * @param array $server
	 * @param string $groupId
	 * @return string
	 * @throws PreConditionNotMetException
	 */
	public function getScimServerGID(array $server, string $groupId): string {
		$params = [
			'filter' => sprintf('externalId eq "%s"', $groupId),
		];
		$results = $this->networkService->request($server, '/Groups', $params, 'GET');
		$success = $results && empty($results['error']);
		$this->logger->{ $success ? 'debug' : 'error' }('SCIM /Groups GET', ['responseBody' => $results]);

		if (!$success) {
			return '';
		}

		$group = array_shift($results['Resources']);
		return $group['id'] ?? '';
	}

	private function _eventSyncSucceeded(array $response): bool {
		if (!array_key_exists('schemas', $response)) {
			// Cannot identify response by schema, so assume it is invalid
			return false;
		}

		$schemas = $response['schemas'];
		return is_array($schemas) && (count($schemas) > 0) && !in_array(Application::SCIM_API_SCHEMA . ':Error', $schemas);
	}

	/**
	 * @param array $server
	 * @return array
	 * @throws PreConditionNotMetException
	 */
	public function verifyScimServer(array $server): array {
		$config = $this->getScimServerConfig($server);

		if (isset($config['error'])) {
			return [
				'error' => 'Unable to fetch SCIM server config',
				'response' => $config,
				'success' => false,
			];
		}

		$schemas = $config['schemas'];
		if (!is_array($schemas) || !in_array(Application::SCIM_CORE_SCHEMA . ':ServiceProviderConfig', $schemas)) {
			return [
				'error' => 'Server does not conform to SCIM schema',
				'success' => false,
			];
		}

		return ['success' => true];
	}

	/**
	 * @param array $server
	 * @return array
	 */
	public function syncScimServer(array $server): array {
		$config = $this->getScimServerConfig($server);

		if (isset($config['error'])) {
			return [];
		}

		$maxBulkOperations = 1;
		$isBulkOperationsSupported = false;

		$bulkConfig = $config['bulk'];
		if (is_array($bulkConfig)) {
			$maxBulkOperations = $bulkConfig['maxOperations'] ?? 1;
			$isBulkOperationsSupported = $bulkConfig['supported'] && ($maxBulkOperations > 1);
		}

		$users = $this->userManager->search('');
		$groups = $this->groupManager->search('');
		$serverIds = [];
		$events = [];

		$userOperations = array_map(function (IUser $user) use ($server, &$serverIds, &$events, $isBulkOperationsSupported): array {
			$userId = $user->getUID();
			$userBulkId = 'User:' . $userId;
			$serverIds[$userBulkId] = $this->getScimServerUID($server, $userId);

			// Some servers may require an email address, so generate a temporary one if it's not provided
			$userEmail = $user->getEMailAddress() ?: filter_var($userId . '@example.com', FILTER_SANITIZE_EMAIL);

			// If user already exists in server, replace existing user, otherwise create new user
			$syncUserOperation = [
				'method' => $serverIds[$userBulkId] ? 'PUT' : 'POST',
				'path' => '/Users' . ($serverIds[$userBulkId] ? ('/' . $serverIds[$userBulkId]) : ''),
				'bulkId' => $userBulkId,
				'data' => [
					'schemas' => [Application::SCIM_CORE_SCHEMA . ':User'],
					'active' => $user->isEnabled(),
					'externalId' => $userId,
					'userName' => $userId,
					'name' => $this->_generateNameAttributes($user->getDisplayName()),
					'emails' => [['value' => $userEmail]],
				],
			];

			$userEvent = [
				'event' => $serverIds[$userBulkId] ? 'User Info Updated' : 'User Created',
				'id' => $userId,
				'success' => false,
			];

			if (!$isBulkOperationsSupported) {
				$response = $this->networkService->request($server, $syncUserOperation['path'], $syncUserOperation['data'], $syncUserOperation['method']);
				$userEvent['success'] = $this->_eventSyncSucceeded($response);
				$this->logger->{ $userEvent['success'] ? 'debug' : 'error' }(sprintf('SCIM %s %s', $syncUserOperation['path'], $syncUserOperation['method']), ['responseBody' => $response]);
				$serverIds[$userBulkId] = $response['id'] ?? '';
			}

			$events[$userBulkId] = $userEvent;
			return $syncUserOperation;
		}, $users);

		$groupOperations = array_map(function (IGroup $group) use ($server, &$serverIds, &$events, $isBulkOperationsSupported): array {
			$groupId = $group->getGID();
			$groupBulkId = 'Group:' . $groupId;
			$serverIds[$groupBulkId] = $this->getScimServerGID($server, $groupId);

			// If group already exists in server, replace existing group, otherwise create new group
			$syncGroupOperation = [
				'method' => $serverIds[$groupBulkId] ? 'PUT' : 'POST',
				'path' => '/Groups' . ($serverIds[$groupBulkId] ? ('/' . $serverIds[$groupBulkId]) : ''),
				'bulkId' => $groupBulkId,
				'data' => [
					'schemas' => [Application::SCIM_CORE_SCHEMA . ':Group'],
					'displayName' => $group->getDisplayName(),
					'externalId' => $groupId,
				],
			];

			$groupEvent = [
				'event' => $serverIds[$groupBulkId] ? 'Group Info Updated' : 'Group Created',
				'id' => $groupId,
				'success' => false,
			];

			if (!$isBulkOperationsSupported) {
				$response = $this->networkService->request($server, $syncGroupOperation['path'], $syncGroupOperation['data'], $syncGroupOperation['method']);
				$groupEvent['success'] = $this->_eventSyncSucceeded($response);
				$this->logger->{ $groupEvent['success'] ? 'debug' : 'error' }(sprintf('SCIM %s %s', $syncGroupOperation['path'], $syncGroupOperation['method']), ['responseBody' => $response]);
				$serverIds[$groupBulkId] = $response['id'] ?? '';
			}

			$events[$groupBulkId] = $groupEvent;
			return $syncGroupOperation;
		}, $groups);

		$bulkOperations = array_values(array_merge($userOperations, $groupOperations));
		if ($isBulkOperationsSupported && ((2 * count($groups) + count($users)) > $maxBulkOperations)) {
			// Total number of operations may exceed $maxBulkOperations, so push all users and groups first
			// Retrieve server IDs of new users and groups for the remaining operations
			$responses = $this->sendBulkRequest($server, $bulkOperations, $maxBulkOperations);

			foreach ($responses as $response) {
				$events[$response['bulkId']]['success'] = $response['status'] < 400;

				if (!$events[$response['bulkId']]['success']) {
					$this->logger->error('SCIM /Bulk operation failed', ['responseBody' => $response]);
					continue;
				}

				if (($response['method'] === 'POST') && preg_match('/\/(Groups|Users)\/([-[:xdigit:]]+)$/', $response['location'] ?? '', $matches)) {
					$serverIds[$response['bulkId']] = $matches[2];
				}
			}
		}

		$memberOperations = [];
		foreach ($groups as $group) {
			$addGroupUsers = array_map(function (IUser $user) use ($serverIds): array {
				$userBulkId = 'User:' . $user->getUID();

				return [
					'op' => 'add',
					'path' => 'members',
					'value' => [['value' => $serverIds[$userBulkId] ?: ('bulkId:' . $userBulkId)]],
				];
			}, $group->getUsers());

			if ($addGroupUsers) {
				$groupId = $group->getGID();
				$groupBulkId = 'Group:' . $groupId;

				// Copy group members to server
				$syncMembersOperation = [
					'method' => 'PATCH',
					'path' => '/Groups/' . ($serverIds[$groupBulkId] ?: ('bulkId:' . $groupBulkId)),
					'bulkId' => 'Members:' . $groupBulkId,
					'data' => [
						'schemas' => [Application::SCIM_API_SCHEMA . ':PatchOp'],
						'Operations' => array_values($addGroupUsers),
					],
				];

				$membersEvent = [
					'event' => 'Group Members Updated',
					'id' => $groupId,
					'success' => false,
				];

				if (!$isBulkOperationsSupported) {
					$response = $this->networkService->request($server, $syncMembersOperation['path'], $syncMembersOperation['data'], $syncMembersOperation['method']);
					$membersEvent['success'] = $this->_eventSyncSucceeded($response);
					$this->logger->{ $membersEvent['success'] ? 'debug' : 'error' }(sprintf('SCIM %s %s', $syncMembersOperation['path'], $syncMembersOperation['method']), ['responseBody' => $response]);
				}

				$events['Members:' . $groupBulkId] = $membersEvent;
				$memberOperations[] = $syncMembersOperation;
			}
		}

		if ($isBulkOperationsSupported) {
			$bulkOperations = array_values(array_merge($bulkOperations, $memberOperations));
			$responses = $this->sendBulkRequest($server, $bulkOperations, $maxBulkOperations);

			foreach ($responses as $response) {
				$events[$response['bulkId']]['success'] = $response['status'] < 400;

				if (!$events[$response['bulkId']]['success']) {
					$this->logger->error('SCIM /Bulk operation failed', ['responseBody' => $response]);
				}
			}
		}

		$succeeded = count(array_filter(array_column($events, 'success')));
		$this->eventDispatcher->dispatchTyped(Operation::ServerSynced->event('Users and groups were synced to SCIM server %s: %d operations succeeded, %d failed', [
			'serverId' => $server['id'] ?? null,
			'succeeded' => $succeeded,
			'failed' => count($events) - $succeeded,
		]));

		return $events;
	}

	/**
	 * @param array $server
	 * @param array $events
	 * @return void
	 */
	public function updateScimServer(array $server, array &$events): void {
		$config = $this->getScimServerConfig($server);

		$maxBulkOperations = 1;
		$isBulkOperationsSupported = false;

		$bulkConfig = $config['bulk'];
		if (is_array($bulkConfig)) {
			$maxBulkOperations = $bulkConfig['maxOperations'] ?? 1;
			$isBulkOperationsSupported = $bulkConfig['supported'] && ($maxBulkOperations > 1);
		}

		if (!$isBulkOperationsSupported) {
			foreach ($events as &$event) {
				$operation = $this->_generateEventParams($event, $server);
				$event['success'] = true;

				if ($operation) {
					$response = $this->networkService->request($server, $operation['path'], $operation['data'] ?? [], $operation['method']);
					$event['success'] = $this->_eventSyncSucceeded($response);
					$this->logger->{ $event['success'] ? 'debug' : 'error' }(sprintf('SCIM %s %s', $operation['path'], $operation['method']), ['responseBody' => $response]);
				}
			}

			return;
		}

		$pendingEvents = $events;
		$i = 0;

		while ($pendingEvents) {
			$operations = [];

			while ($pendingEvents && (count($operations) < $maxBulkOperations)) {
				$nextEvent = array_shift($pendingEvents);

				$operation = $this->_generateEventParams($nextEvent, $server);
				if ($operation) {
					$operations[$i] = $operation;
				}

				$i++;
			}

			$operationEvents = array_keys($operations);
			$operations = array_values($operations);
			$responses = $this->sendBulkRequest($server, $operations, $maxBulkOperations);

			for ($j = 0; $j < count($responses); $j++) {
				$success = $responses[$j]['status'] < 400;
				$events[$operationEvents[$j]]['success'] = $events[$operationEvents[$j]]['success'] && $success;

				if (!$success) {
					$this->logger->error('SCIM /Bulk operation failed', ['responseBody' => $responses[$j]]);
				}
			}
		}
	}

	private function _generateNameAttributes(string $displayName): array {
		$name = $this->nameParser->parse($displayName);

		return [
			// Some servers may require a family name; if empty, repeat given name
			'familyName' => $name->getLastname() ?: $name->getFirstname(),
			// Given name should always be non-empty
			'givenName' => $name->getFirstname(),
		];
	}

	private function _generateEventParams(array $event, array $server): array {
		if (isset($event['group_id'])) {
			// Get the corresponding group ID on the SCIM server,
			// or use a bulk ID if group hasn't been created yet
			$serverGroupId = $this->getScimServerGID($server, $event['group_id']) ?: ('bulkId:Group:' . $event['group_id']);
		}

		if (isset($event['user_id'])) {
			// Get the corresponding user ID on the SCIM server,
			// or use a bulk ID if user hasn't been created yet
			$serverUserId = $this->getScimServerUID($server, $event['user_id']) ?: ('bulkId:User:' . $event['user_id']);
		}

		if ($event['event'] === 'UserAddedEvent') {
			return [
				'method' => 'PATCH',
				'path' => '/Groups/' . $serverGroupId,
				'data' => [
					'schemas' => [Application::SCIM_API_SCHEMA . ':PatchOp'],
					'Operations' => [
						[
							'op' => 'add',
							'path' => 'members',
							'value' => [['value' => $serverUserId]],
						],
					],
				],
			];
		}

		if ($event['event'] === 'UserChangedEvent') {
			if (!in_array($event['feature'], array_keys(self::ALLOWED_USER_ATTRIBUTES))) {
				return [];
			}

			$newValue = $event['value'];

			if ($event['feature'] === 'displayName') {
				$newValue = $this->_generateNameAttributes($event['value']);
			}

			if ($event['feature'] === 'eMailAddress') {
				$newValue = [['value' => $event['value']]];
			}

			return [
				'method' => 'PATCH',
				'path' => '/Users/' . $serverUserId,
				'data' => [
					'schemas' => [Application::SCIM_API_SCHEMA . ':PatchOp'],
					'Operations' => [
						[
							'op' => 'replace',
							'path' => self::ALLOWED_USER_ATTRIBUTES[$event['feature']],
							'value' => $newValue,
						],
					],
				],
			];
		}

		if ($event['event'] === 'UserCreatedEvent') {
			$displayName = $this->userManager->getDisplayName($event['user_id']);

			if ($displayName === null) {
				// User was probably deleted after this event, but create user anyway
				// so that the corresponding UserDeletedEvent can be processed correctly
				$displayName = 'Deleted User';
			}

			// If user already exists on server, replace the existing user instead
			$serverUserExists = !str_starts_with($serverUserId, 'bulkId:');

			// Some servers may require an email address, so generate a temporary one here
			// If an email address is set on account creation, it will be updated in the UserChangedEvent
			$userEmail = filter_var($event['user_id'] . '@example.com', FILTER_SANITIZE_EMAIL);

			return [
				'method' => $serverUserExists ? 'PUT' : 'POST',
				'path' => '/Users' . ($serverUserExists ? ('/' . $serverUserId) : ''),
				'bulkId' => 'User:' . $event['user_id'],
				'data' => [
					'schemas' => [Application::SCIM_CORE_SCHEMA . ':User'],
					'active' => true,
					'externalId' => $event['user_id'],
					'userName' => $event['user_id'],
					'name' => $this->_generateNameAttributes($displayName),
					'emails' => [['value' => $userEmail]],
				],
			];
		}

		if ($event['event'] === 'UserDeletedEvent') {
			return [
				'method' => 'DELETE',
				'path' => '/Users/' . $serverUserId,
			];
		}

		if ($event['event'] === 'UserRemovedEvent') {
			return [
				'method' => 'PATCH',
				'path' => '/Groups/' . $serverGroupId,
				'data' => [
					'schemas' => [Application::SCIM_API_SCHEMA . ':PatchOp'],
					'Operations' => [
						[
							'op' => 'remove',
							'path' => 'members',
							'value' => [['value' => $serverUserId]],
						],
					],
				],
			];
		}

		if ($event['event'] === 'GroupChangedEvent') {
			if ($event['feature'] !== 'displayName') {
				// Only displayName attribute is supported for now
				return [];
			}

			return [
				'method' => 'PATCH',
				'path' => '/Groups/' . $serverGroupId,
				'data' => [
					'schemas' => [Application::SCIM_API_SCHEMA . ':PatchOp'],
					'Operations' => [
						[
							'op' => 'replace',
							'path' => $event['feature'],
							'value' => $event['value'],
						],
					],
				],
			];
		}

		if ($event['event'] === 'GroupCreatedEvent') {
			// If group already exists on server, replace the existing group instead
			$serverGroupExists = !str_starts_with($serverGroupId, 'bulkId:');

			return [
				'method' => $serverGroupExists ? 'PUT' : 'POST',
				'path' => '/Groups' . ($serverGroupExists ? ('/' . $serverGroupId) : ''),
				'bulkId' => 'Group:' . $event['group_id'],
				'data' => [
					'schemas' => [Application::SCIM_CORE_SCHEMA . ':Group'],
					'externalId' => $event['group_id'],
					'displayName' => $event['group_id'],
				],
			];
		}

		if ($event['event'] === 'GroupDeletedEvent') {
			return [
				'method' => 'DELETE',
				'path' => '/Groups/' . $serverGroupId,
			];
		}

		// Default case (unknown event)
		$this->logger->warning(
			sprintf('Unable to process unknown event (%s), skipping.', $event['event']),
			['event' => $event],
		);
		return [];
	}
}
