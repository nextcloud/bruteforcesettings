<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BruteForceSettings\Controller;

use OCA\BruteForceSettings\AuditLog\AuditEventFactory;
use OCA\BruteForceSettings\AuditLog\Operation;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSPreconditionFailedException;
use OCP\AppFramework\OCSController;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IConfig;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;

class AttemptsController extends OCSController {
	/**
	 * The server blocks per action and cannot list the actions of an address, so only those that lock out people are named
	 */
	private const ACTIONS = [
		'login',
		'sudo',
		'solveChallenge',
		'passwordResetEmail',
		'publicLinkAuth',
		'public_dav_auth',
	];

	public function __construct(
		string $appName,
		IRequest $request,
		private readonly IThrottler $throttler,
		private readonly IConfig $config,
		private readonly IEventDispatcher $eventDispatcher,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * @throws OCSBadRequestException
	 */
	public function show(string $ip): DataResponse {
		$this->validate($ip);

		$this->eventDispatcher->dispatchTyped(AuditEventFactory::create(
			Operation::AttemptsViewed,
			'Brute-force attempts viewed for %s',
			['ip' => $ip],
		));

		return new DataResponse($this->getStatus($ip));
	}

	/**
	 * @throws OCSBadRequestException
	 * @throws OCSPreconditionFailedException
	 */
	#[PasswordConfirmationRequired(strict: true)]
	public function reset(string $ip): DataResponse {
		$this->validate($ip);

		// The server silently ignores the reset in these cases
		if (!$this->isProtectionEnabled() || $this->throttler->isBypassListed($ip)) {
			throw new OCSPreconditionFailedException();
		}

		$this->throttler->resetDelayForIP($ip);

		$this->eventDispatcher->dispatchTyped(AuditEventFactory::create(
			Operation::AttemptsReset,
			'Brute-force attempts reset for %s',
			['ip' => $ip],
		));

		return new DataResponse($this->getStatus($ip));
	}

	private function validate(string $ip): void {
		if (!filter_var($ip, FILTER_VALIDATE_IP)) {
			throw new OCSBadRequestException();
		}
	}

	private function isProtectionEnabled(): bool {
		return $this->config->getSystemValueBool('auth.bruteforce.protection.enabled', true);
	}

	/**
	 * @return array{ip: string, protectionEnabled: bool, bypassListed: bool, attempts: int, limitReached: bool, blockedActions: list<string>}
	 */
	private function getStatus(string $ip): array {
		$maxAttempts = $this->config->getSystemValueInt('auth.bruteforce.max-attempts', IThrottler::MAX_ATTEMPTS);
		// Same condition as in IThrottler::sleepDelayOrThrowOnMax(), which blocks but no longer sleeps
		$limitReached = fn (string $action): bool => $this->throttler->getAttempts($ip, $action, 0.5) > $maxAttempts;
		// Attempts of all actions, so below the limit no action is blocked
		$anyLimitReached = $limitReached('');

		return [
			'ip' => $ip,
			'protectionEnabled' => $this->isProtectionEnabled(),
			'bypassListed' => $this->throttler->isBypassListed($ip),
			'attempts' => $this->throttler->getAttempts($ip),
			'limitReached' => $anyLimitReached,
			'blockedActions' => $anyLimitReached ? array_values(array_filter(self::ACTIONS, $limitReached)) : [],
		];
	}
}
