<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BruteForceSettings\Tests\AuditLog;

use OCA\BruteForceSettings\AuditLog\Operation;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use PHPUnit\Framework\MockObject\MockObject;

trait AuditEventExpectations {
	private IEventDispatcher&MockObject $eventDispatcher;

	private function expectAuditEvent(Operation $operation, string $message, array $parameters): void {
		$this->eventDispatcher->expects($this->once())
			->method('dispatchTyped')
			->with($this->callback(fn (CriticalActionPerformedEvent $event): bool => $event->getLogMessage() === $message
				&& $event->getParameters() === $parameters
				&& AuditEventHelper::hasOperation($event, $operation->value)));
	}

	private function expectNoAuditEvent(): void {
		$this->eventDispatcher->expects($this->never())
			->method('dispatchTyped');
	}
}
