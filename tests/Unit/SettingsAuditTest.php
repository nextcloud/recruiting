<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Recruiting\Tests\Unit;

use OCA\Recruiting\AuditLog\AuditLogger;
use OCA\Recruiting\AuditLog\Operation;
use OCA\Recruiting\Controller\SettingsController;
use OCA\Recruiting\Service\ConfigService;
use OCA\Recruiting\Service\IngestionService;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Admin settings changes are audit logged by name, never with their values.
 */
class SettingsAuditTest extends TestCase {
	private IRequest&MockObject $request;
	private ConfigService&MockObject $config;
	private IGroupManager&MockObject $groupManager;
	private AuditLogger&MockObject $auditLogger;
	private SettingsController $controller;

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->config = $this->createMock(ConfigService::class);
		$this->config->method('getImapConfig')->willReturn(['host' => '', 'port' => 993, 'security' => 'ssl', 'user' => '', 'password' => '']);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->auditLogger = $this->createMock(AuditLogger::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->controller = new SettingsController(
			'recruiting',
			$this->request,
			$this->config,
			$this->createMock(IngestionService::class),
			$this->groupManager,
			$l10n,
			$this->auditLogger,
		);
	}

	public function testChangedSettingNamesAreAuditLogged(): void {
		$this->request->method('getParams')->willReturn([
			'hrGroup' => 'hr',
			'retentionDays' => '180',
			'imapEnabled' => true,
			'imapHost' => 'imap.example.org',
			'imapUser' => 'jobs',
			'imapPassword' => 'secret',
		]);
		$this->groupManager->method('groupExists')->with('hr')->willReturn(true);
		$this->auditLogger->expects($this->once())->method('log')
			->with(Operation::SettingsUpdated, 'Recruiting settings were changed: %s', [
				'keys' => 'hrGroup, retentionDays, imapEnabled, imapHost, imapPort, imapSecurity, imapUser, imapPassword',
			]);

		$this->assertSame(Http::STATUS_OK, $this->controller->update()->getStatus());
	}

	public function testUnchangedImapPasswordIsNotNamed(): void {
		$this->request->method('getParams')->willReturn(['imapHost' => 'imap.example.org']);
		$this->auditLogger->expects($this->once())->method('log')
			->with(Operation::SettingsUpdated, 'Recruiting settings were changed: %s', [
				'keys' => 'imapHost, imapPort, imapSecurity, imapUser',
			]);

		$this->controller->update();
	}

	public function testSettingsSavedBeforeAValidationErrorAreAuditLogged(): void {
		$this->request->method('getParams')->willReturn(['senderName' => 'HR', 'senderEmail' => 'not-an-address', 'retentionDays' => '30']);
		$this->config->expects($this->never())->method('setRetentionDays');
		$this->auditLogger->expects($this->once())->method('log')
			->with(Operation::SettingsUpdated, 'Recruiting settings were changed: %s', ['keys' => 'senderName']);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->update()->getStatus());
	}

	public function testRejectedChangeIsNotAuditLogged(): void {
		$this->request->method('getParams')->willReturn(['hrGroup' => 'missing']);
		$this->groupManager->method('groupExists')->willReturn(false);
		$this->config->expects($this->never())->method('setHrGroup');
		$this->auditLogger->expects($this->never())->method('log');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->update()->getStatus());
	}

	public function testRequestWithoutSettingsIsNotAuditLogged(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->auditLogger->expects($this->never())->method('log');

		$this->controller->update();
	}
}
