<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\BruteForceSettings\Tests\Controller;

use OCA\BruteForceSettings\AuditLog\Operation;
use OCA\BruteForceSettings\Controller\AttemptsController;
use OCA\BruteForceSettings\Tests\AuditLog\AuditEventExpectations;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\OCS\OCSBadRequestException;
use OCP\AppFramework\OCS\OCSPreconditionFailedException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IConfig;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Test\TestCase;

class AttemptsControllerTest extends TestCase {
	use AuditEventExpectations;

	private IThrottler&MockObject $throttler;
	private IConfig&MockObject $config;
	private AttemptsController $controller;
	private bool $protectionEnabled = true;

	public function setUp(): void {
		parent::setUp();

		$this->throttler = $this->createMock(IThrottler::class);
		$this->config = $this->createMock(IConfig::class);
		$this->config->method('getSystemValueBool')
			->willReturnCallback(fn (): bool => $this->protectionEnabled);
		$this->config->method('getSystemValueInt')
			->with('auth.bruteforce.max-attempts')
			->willReturn(10);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);
		$this->controller = new AttemptsController(
			'bruteforcesettings',
			$this->createMock(IRequest::class),
			$this->throttler,
			$this->config,
			$this->eventDispatcher,
		);
	}

	public function testShowListsOnlyActionsAboveTheLimit(): void {
		$this->throttler->method('getAttempts')
			->willReturnCallback(static fn (string $ip, string $action = '', float $maxAgeHours = 12): int => match ([$action, $maxAgeHours]) {
				['', 12.0] => 25,
				['', 0.5] => 21,
				['login', 0.5] => 11,
				['sudo', 0.5] => 10,
				default => 0,
			});
		$this->expectAuditEvent(Operation::AttemptsViewed, 'Brute-force attempts viewed for %s', ['ip' => '192.0.2.1']);

		$this->assertSame([
			'ip' => '192.0.2.1',
			'protectionEnabled' => true,
			'bypassListed' => false,
			'attempts' => 25,
			'limitReached' => true,
			'blockedActions' => ['login'],
		], $this->controller->show('192.0.2.1')->getData());
	}

	public function testShowReportsLimitReachedByUnknownAction(): void {
		$this->throttler->method('getAttempts')
			->willReturnCallback(static fn (string $ip, string $action = ''): int => $action === '' ? 11 : 0);

		$status = $this->controller->show('192.0.2.1')->getData();
		$this->assertTrue($status['limitReached']);
		$this->assertSame([], $status['blockedActions']);
	}

	public function testReset(): void {
		$this->throttler->expects($this->once())
			->method('resetDelayForIP')
			->with('2001:db8::1');
		$this->expectAuditEvent(Operation::AttemptsReset, 'Brute-force attempts reset for %s', ['ip' => '2001:db8::1']);

		$this->assertSame([], $this->controller->reset('2001:db8::1')->getData()['blockedActions']);
	}

	public static function dataResetWithoutEffect(): array {
		return [
			'protection disabled' => [false, false],
			'allow-listed' => [true, true],
		];
	}

	#[DataProvider('dataResetWithoutEffect')]
	public function testResetWithoutEffectFails(bool $protectionEnabled, bool $bypassListed): void {
		$this->protectionEnabled = $protectionEnabled;
		$this->throttler->method('isBypassListed')->willReturn($bypassListed);
		$this->throttler->expects($this->never())->method('resetDelayForIP');
		$this->expectNoAuditEvent();

		$this->expectException(OCSPreconditionFailedException::class);
		$this->controller->reset('192.0.2.1');
	}

	public static function dataInvalidIp(): array {
		return [
			'text' => ['foo'],
			'range' => ['192.0.2.0/24'],
			'zone' => ['fe80::1%eth0'],
		];
	}

	#[DataProvider('dataInvalidIp')]
	public function testShowRejectsInvalidIp(string $ip): void {
		$this->expectNoAuditEvent();

		$this->expectException(OCSBadRequestException::class);
		$this->controller->show($ip);
	}

	#[DataProvider('dataInvalidIp')]
	public function testResetRejectsInvalidIp(string $ip): void {
		$this->throttler->expects($this->never())->method('resetDelayForIP');

		$this->expectException(OCSBadRequestException::class);
		$this->controller->reset($ip);
	}

	public function testAccessIsRestricted(): void {
		foreach (['show', 'reset'] as $name) {
			$method = new \ReflectionMethod(AttemptsController::class, $name);
			$this->assertEmpty($method->getAttributes(NoAdminRequired::class));
			$this->assertEmpty($method->getAttributes(PublicPage::class));
		}
		$attributes = (new \ReflectionMethod(AttemptsController::class, 'reset'))->getAttributes(PasswordConfirmationRequired::class);
		$this->assertCount(1, $attributes);
		$this->assertTrue($attributes[0]->newInstance()->getStrict());
	}
}
